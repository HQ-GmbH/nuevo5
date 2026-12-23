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
use Nuevo5\AdminApi\Routing\PluginRouteGuard;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Extension\PluginFolders;
use Nuevo5\PluginSdk\Internal\AclRights;
use Nuevo5\PluginSdk\Internal\PluginFaults;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Rules for the routes of plugins (docs/admin-api/plugins.md).
 */
class PluginRouteGuardTest extends TestCase
{
    private PluginWorld $world;

    private PluginFaults $faults;

    private RouteCollection $routes;

    private PluginRouteGuard $guard;

    protected function setUp(): void
    {
        $this->world = new PluginWorld();
        $this->world->write('AcmeOne/Resources/admin/extension.json', '{"sdk": "1.0", "prefix": "acme-one"}');
        $this->world->write('AcmeFree/AcmeFree.php', '<?php');
        $this->world->write('AcmeOther/AcmeOther.php', '<?php');
        $folders = new PluginFolders(['AcmeOne' => $this->world->root . '/AcmeOne', 'AcmeFree' => $this->world->root . '/AcmeFree', 'AcmeOther' => $this->world->root . '/AcmeOther'], [], [], '/');
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([['resource' => 'article', 'privilege' => 'read']]);
        $this->faults = new PluginFaults(new NullLogger());
        $this->guard = new PluginRouteGuard(new ExtensionRegistry($folders, $connection, $this->faults), $this->faults, new AclRights($connection, $folders));
        $this->routes = new RouteCollection();
        $this->routes->add('plugins.config', new Route('/v1/plugins/{name}/config', methods: ['GET']));
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testRoutesStartWithThePrefixOfTheManifest(): void
    {
        static::assertTrue($this->add('AcmeOne', 'plugin.acme_one.list', '/v1/plugins/acme-one/list'));
        static::assertTrue($this->add('AcmeOne', 'plugin.acme_one.next', '/v2/plugins/acme-one/list'));
        foreach ([
            ['plugin.acme_one.shops', '/v1/shops', 'must start with "/plugins/acme-one/"'],
            ['plugin.acme_one.root', '/v1/plugins/acme-one', 'must start with "/plugins/acme-one/"'],
            ['plugin.acme_one.similar', '/v1/plugins/acme-one-more/list', 'must start with "/plugins/acme-one/"'],
            ['plugin.acme_one.any', '/v1/plugins/{name}/x', 'must start with "/plugins/acme-one/"'],
            ['plugin.acme.other', '/v1/plugins/acme-one/other', 'must start with "plugin.acme_one."'],
            ['plugin.acme_one.list', '/v1/plugins/acme-one/again', 'name is used twice'],
            ['plugin.acme_one.again', '/v1/plugins/acme-one/list', 'already go to the route "plugin.acme_one.list"'],
            ['plugin.acme_one.config', '/v1/plugins/acme-one/config', 'already go to the route "plugins.config"'],
        ] as [$name, $path, $reason]) {
            static::assertFalse($this->add('AcmeOne', $name, $path), $path);
            static::assertStringContainsString($reason, array_column($this->faults->of('AcmeOne'), 'message')[\count($this->faults->of('AcmeOne')) - 1]);
        }
    }

    public function testRouteHiddenByAnotherIsFound(): void
    {
        static::assertTrue($this->add('AcmeOne', 'plugin.acme_one.a', '/v1/plugins/acme-one/{id}'));
        static::assertFalse($this->add('AcmeOne', 'plugin.acme_one.b', '/v1/plugins/acme-one/export'), 'taken by {id}');
        static::assertFalse($this->add('AcmeOne', 'plugin.acme_one.c', '/v1/plugins/acme-one/{key}'));
        static::assertTrue($this->add('AcmeOne', 'plugin.acme_one.d', '/v1/plugins/acme-one/{id}', 'POST'), 'another method');
        static::assertTrue($this->add('AcmeOne', 'plugin.acme_one.e', '/v1/plugins/acme-one/items/{id}', requirements: ['id' => '[0-9]+']));
        static::assertTrue($this->add('AcmeOne', 'plugin.acme_one.f', '/v1/plugins/acme-one/items/export'), 'no number');
        static::assertFalse($this->add('AcmeOne', 'plugin.acme_one.g', '/v1/plugins/acme-one/items/12'));
    }

    public function testPluginWithoutAManifestOwnsTheFirstPrefixItUses(): void
    {
        static::assertFalse($this->add('AcmeFree', 'plugin.acme_one.x', '/v1/plugins/acme-one/x'), 'belongs to a manifest');
        static::assertTrue($this->add('AcmeFree', 'plugin.acme_free.x', '/v1/plugins/acme-free/x'));
        static::assertFalse($this->add('AcmeFree', 'plugin.acme_second.x', '/v1/plugins/acme-second/x'), 'one prefix only');
        static::assertFalse($this->add('AcmeOther', 'plugin.acme_free.y', '/v1/plugins/acme-free/y'));
        static::assertTrue($this->add('AcmeOther', 'plugin.acme_second.x', '/v1/plugins/acme-second/x'), 'a refused route reserves nothing');
    }

    public function testMissingRightIsAHintOnly(): void
    {
        foreach (['public', 'authenticated', 'article:read'] as $acl) {
            $this->guard->hintAtUnknownRight('AcmeOne', 'plugin.acme_one.x', $acl);
        }
        static::assertSame([], $this->faults->of('AcmeOne'));
        $this->guard->hintAtUnknownRight('AcmeOne', 'plugin.acme_one.x', 'acme_one:read');
        $this->guard->hintAtUnknownRight('AcmeOne', 'plugin.acme_one.x', 'acme_one:read');
        static::assertSame(['warning'], array_column($this->faults->of('AcmeOne'), 'level'), 'named once');
    }

    /**
     * @param array<string, string> $requirements
     */
    private function add(string $plugin, string $name, string $path, string $method = 'GET', array $requirements = []): bool
    {
        $route = new Route($path, requirements: $requirements, methods: [$method]);
        $accepted = $this->guard->accepts($plugin, $name, $route, $this->routes);
        if ($accepted) {
            $this->routes->add($name, $route);
        }

        return $accepted;
    }
}
