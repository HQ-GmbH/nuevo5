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
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Routing\PluginRouteGuard;
use Nuevo5\AdminApi\Routing\RouteLoader;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Extension\PluginFolders;
use Nuevo5\PluginSdk\Internal\AclRights;
use Nuevo5\PluginSdk\Internal\PluginFaults;
use Nuevo5\PluginSdk\Webhook\IncomingWebhook;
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
        $folders = new PluginFolders(['AcmeOne' => $this->world->root . '/AcmeOne', 'AcmeFree' => $this->world->root . '/AcmeFree'], [], [], '/');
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

    public function testPluginWithoutAManifestKeepsItsRoutes(): void
    {
        $this->routes->add('shops.list', new Route('/v1/shops', methods: ['GET']));
        $this->routes->add('articles.detail', new Route('/v1/articles/{id}', requirements: ['id' => '[0-9]+'], methods: ['GET']));

        static::assertTrue($this->add('AcmeFree', 'plugin.acme_free.x', '/v1/plugins/acme-free/x'));
        static::assertSame([], $this->guard->hints('AcmeFree'), 'follows the rules');
        static::assertTrue($this->add('AcmeFree', 'acme.list', '/v1/acme/list'));
        static::assertTrue($this->add('AcmeFree', 'acme.create', '/v1/shops', 'POST'), 'nobody has this method');
        static::assertTrue($this->add('AcmeFree', 'acme.export', '/v1/articles/export'), 'no number');
        static::assertTrue($this->add('AcmeFree', 'acme.name', '/v1/plugins/acme-free/name'));
        static::assertSame([], $this->faults->of('AcmeFree'), 'nothing in the log');
        static::assertCount(4, $hints = $this->guard->hints('AcmeFree'));
        static::assertStringContainsString('"acme.list" (/v1/acme/list) does not follow the rules for plugins. Its path must start with "/plugins/<prefix>/".', $hints[0]);
        static::assertStringContainsString('Its name must start with "plugin.acme_free.".', $hints[3]);

        foreach ([
            ['acme.shops', '/v1/shops', 'already go to the route "shops.list"'],
            ['acme.article', '/v1/articles/12', 'already go to the route "articles.detail"'],
            ['shops.list', '/v1/acme/shops', 'name is used twice'],
            ['acme.again', '/v1/acme/list', 'already go to the route "acme.list"'],
            ['plugin.acme_one.x', '/v1/plugins/acme-one/x', 'belongs to the plugin AcmeOne'],
        ] as $index => [$name, $path, $reason]) {
            static::assertFalse($this->add('AcmeFree', $name, $path), $path);
            static::assertStringContainsString($reason, $this->faults->of('AcmeFree')[$index]['message']);
        }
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

    public function testRoutesForMessagesOfOtherServices(): void
    {
        $controller = new class() {
            public function open(): void
            {
            }

            #[IncomingWebhook(secret: 'acme-one')]
            public function checked(): void
            {
            }

            #[IncomingWebhook(secret: 'acme-one', maxBytes: 0)]
            public function invalid(): void
            {
            }
        };
        $add = function (string $method, string $acl, string $verb = 'POST') use ($controller): bool {
            $name = 'plugin.acme_one.' . $method . strtolower($acl . $verb);
            $route = new Route('/v1/plugins/acme-one/' . $name, [RouteLoader::ATTR_CONTROLLER => $controller::class, RouteLoader::ATTR_METHOD => $method, RouteLoader::ATTR_ACL => $acl], methods: [$verb]);

            return $this->guard->accepts('AcmeOne', $name, $route, $this->routes);
        };
        static::assertTrue($add('checked', AdminRoute::ACL_PUBLIC));
        static::assertTrue($add('open', AdminRoute::ACL_PUBLIC, 'GET'));
        static::assertTrue($add('open', AdminRoute::ACL_AUTHENTICATED));
        static::assertSame([], $this->guard->hints('AcmeOne'));

        static::assertTrue($add('open', AdminRoute::ACL_PUBLIC));
        static::assertTrue($add('checked', AdminRoute::ACL_AUTHENTICATED));
        static::assertCount(2, $hints = $this->guard->hints('AcmeOne'));
        static::assertStringContainsString('without a check of the sender', $hints[0]);
        static::assertStringContainsString('only works with the ACL rule "public"', $hints[1]);

        static::assertSame([], $this->faults->of('AcmeOne'));
        static::assertFalse($add('invalid', AdminRoute::ACL_PUBLIC), 'only this route is missing, the Admin API goes on');
        static::assertStringContainsString('1 byte to 10 MB', $this->faults->of('AcmeOne')[0]['message']);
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
