<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Shopware\Tests\Unit\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\PluginSdk\Internal\OriginStack;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\User\Role;
use Shopware_Components_Acl;
use Shopware_Components_Auth;
use stdClass;

/**
 * User of a run in the background: refused when locked, new rules of the ACL, identity for the core and the previous
 * one put back.
 */
class RunUsersTest extends TestCase
{
    /**
     * @var array<string, object>
     */
    private array $services = [];

    /**
     * @var array<string, mixed>|false
     */
    private array|false $row = ['id' => '3', 'username' => 'anna', 'name' => 'Anna', 'email' => 'anna@example.org', 'roleID' => '2', 'localeID' => '1', 'role_id' => '2'];

    private int $enabled = 1;

    private int $aclResets = 0;

    public function testContextOfUserAndToken(): void
    {
        $users = $this->users();
        $context = $users->context(3, null);
        static::assertSame(3, $context->getIdentity()?->id);
        static::assertNull($context->getIntegrationTokenId());
        static::assertSame(1, $this->aclResets, 'rules read again');
        static::assertSame(['userId' => 3, 'tokenId' => null, 'name' => 'Anna'], RunUsers::of($context));

        $context = $users->context(null, 8);
        static::assertSame(0, $context->getIdentity()?->id);
        static::assertSame('integration:Anna', $context->getIdentity()->username);
        static::assertSame(['userId' => null, 'tokenId' => 8, 'name' => 'Anna'], RunUsers::of($context));
    }

    public function testLockedUserAndDisabledRole(): void
    {
        $this->enabled = 0;
        static::assertSame('user_locked', $this->refusal());
        $this->enabled = 1;
        $this->row = false;
        static::assertSame('user_locked', $this->refusal());
    }

    public function testActsAsTheUser(): void
    {
        $users = $this->users();
        $context = $users->context(3, null);
        $name = $users->actAs($context, function (): string {
            $auth = $this->services['auth'];
            static::assertInstanceOf(Shopware_Components_Auth::class, $auth);
            static::assertTrue($auth->hasIdentity());

            return $auth->getIdentity()->username;
        });
        static::assertSame('anna', $name);
        static::assertArrayNotHasKey('auth', $this->services);

        $previous = new stdClass();
        $this->services['auth'] = $previous;
        $users->actAs($context, static fn (): bool => true);
        static::assertSame($previous, $this->services['auth']);
    }

    private function refusal(): mixed
    {
        try {
            $this->users()->context(3, null);
        } catch (ProblemException $exception) {
            return $exception->toArray()['code'] ?? null;
        }

        return null;
    }

    private function users(): RunUsers
    {
        $this->services['acl'] = static::createStub(Shopware_Components_Acl::class);
        $container = static::createStub(Container::class);
        $container->method('get')->willReturnCallback(fn (string $name): ?object => $this->services[$name] ?? null);
        $container->method('initialized')->willReturnCallback(fn (string $name): bool => isset($this->services[$name]));
        $container->method('set')->willReturnCallback(function (string $name, object $service): void {
            $this->services[$name] = $service;
        });
        $container->method('reset')->willReturnCallback(function (string $name): void {
            if ($name === 'acl') {
                ++$this->aclResets;

                return;
            }
            unset($this->services[$name]);
        });
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturnCallback(fn (): array|false => $this->row);
        $role = new Role();
        $role->setEnabled($this->enabled);
        $models = static::createStub(ModelManager::class);
        $models->method('find')->willReturnCallback(static fn (string $class): ?object => $class === Role::class ? $role : null);

        return new RunUsers($container, $connection, $models, new OriginStack($container));
    }
}
