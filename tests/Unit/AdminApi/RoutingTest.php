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

use InvalidArgumentException;
use LogicException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Routing\RouteLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;

/**
 * Route attributes, route loading and the configurable paths of the Admin API.
 */
class RoutingTest extends TestCase
{
    public function testRequirementsKeepStaticPathsApart(): void
    {
        $routes = RouteLoader::load(AdminApiModules::controllers());
        $detail = $routes->get('customers.detail');
        static::assertNotNull($detail);
        static::assertSame('[1-9][0-9]{0,9}', $detail->getRequirement('id'));
        static::assertNull($routes->get('customers.schema')?->getRequirement('id'));
    }

    /**
     * The loader of the container has no wildcard imports: a service file without its line in admin-api.xml would be
     * ignored silently.
     */
    public function testEveryServiceFileIsImported(): void
    {
        $files = array_map(static fn (string $module): string => 'admin-api/' . $module . '.xml', AdminApiModules::names());
        $imports = AdminApiModules::imports();
        sort($imports);

        static::assertNotEmpty($files);
        static::assertSame($files, $imports, 'Every file in DependencyInjection/admin-api/ needs one import in admin-api.xml');
        foreach (AdminApiModules::names() as $module) {
            static::assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $module);
        }
    }

    public function testRouteTablesBelongToModules(): void
    {
        static::assertSame(
            [],
            array_values(array_diff(AdminApiModules::filesIn(AdminApiModules::ROUTE_DIR, 'php'), AdminApiModules::names())),
            'Route tables without a service file of the same name'
        );
    }

    /**
     * Every route of the core has an expected method, path and privilege. The check runs in both directions, so no
     * route gets in without a decision on its privilege.
     */
    #[DataProvider('modules')]
    public function testRoutesOfTheModule(string $module): void
    {
        static::assertSame(
            AdminApiModules::expectedRoutes($module),
            AdminApiModules::routes($module),
            sprintf('tests/Unit/AdminApi/routes/%s.php must list exactly the routes of the module with [method and path, privilege]', $module)
        );
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function modules(): iterable
    {
        foreach (AdminApiModules::names() as $module) {
            yield $module => [$module];
        }
    }

    /**
     * Route names and paths are unique across all modules ({@see RouteLoader::load()} throws otherwise), and no request
     * matches two routes. So the order of the modules in admin-api.xml has no influence.
     */
    public function testNoRequestMatchesTwoRoutes(): void
    {
        $routes = RouteLoader::load(AdminApiModules::controllers())->all();
        static::assertGreaterThan(200, \count($routes));

        $names = array_keys($routes);
        $overlaps = [];
        foreach ($names as $index => $first) {
            foreach (\array_slice($names, $index + 1) as $second) {
                if (array_intersect($routes[$first]->getMethods(), $routes[$second]->getMethods()) !== [] && self::overlap($routes[$first], $routes[$second])) {
                    $overlaps[] = $first . ' and ' . $second;
                }
            }
        }
        static::assertSame([], $overlaps, 'Add a requirement for the placeholder, e.g. requirements: [\'id\' => \'[1-9][0-9]{0,9}\']');
    }

    public function testOverlappingRoutesAreFound(): void
    {
        $detail = new Route('/v1/items/{id}');
        static::assertTrue(self::overlap($detail, new Route('/v1/items/schema')));
        static::assertTrue(self::overlap($detail, new Route('/v1/{type}/schema')));
        static::assertFalse(self::overlap($detail, new Route('/v1/items/{id}/files')));
        static::assertFalse(self::overlap(new Route('/v1/items/{id}', [], ['id' => '[0-9]+']), new Route('/v1/items/schema')));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function invalidRoutes(): iterable
    {
        yield 'path without slash' => [['path' => 'me', 'methods' => ['GET'], 'name' => 'x', 'acl' => 'public']];
        yield 'no method' => [['path' => '/x', 'methods' => [], 'name' => 'x', 'acl' => 'public']];
        yield 'bad name' => [['path' => '/x', 'methods' => ['GET'], 'name' => 'X-Y', 'acl' => 'public']];
        yield 'empty acl' => [['path' => '/x', 'methods' => ['GET'], 'name' => 'x', 'acl' => '']];
        yield 'acl without privilege' => [['path' => '/x', 'methods' => ['GET'], 'name' => 'x', 'acl' => 'order']];
        yield 'version 0' => [['path' => '/x', 'methods' => ['GET'], 'name' => 'x', 'acl' => 'public', 'version' => 0]];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('invalidRoutes')]
    public function testInvalidRouteAttributeIsRejected(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminRoute(...$arguments);
    }

    public function testDuplicateRouteIsRejected(): void
    {
        $this->expectException(LogicException::class);
        RouteLoader::load([new DuplicateRouteFixture()]);
    }

    public function testDefaultPaths(): void
    {
        $paths = new AdminPaths([]);

        static::assertSame('admin', $paths->getAdminPath());
        static::assertSame('admin-api', $paths->getApiPath());
        static::assertTrue($paths->isApiRequest('/admin-api/v1/me'));
        static::assertTrue($paths->isApiRequest('/admin-api'));
        static::assertFalse($paths->isApiRequest('/admin-apix/v1/me'));
        static::assertFalse($paths->isApiRequest('/admin/'));
        static::assertTrue($paths->isAdminRequest('/admin'));
        static::assertTrue($paths->isAdminRequest('/admin/orders/5'));
        static::assertFalse($paths->isAdminRequest('/admin-api/v1/me'));
        static::assertFalse($paths->isAdminRequest('/administration'));
        static::assertSame('/v1/me', $paths->stripApiPrefix('/admin-api/v1/me'));
        static::assertSame('/', $paths->stripApiPrefix('/admin-api'));
        static::assertSame('/shop/admin-api/', $paths->getApiCookiePath('/shop'));
        static::assertSame('/admin-api/', $paths->getApiCookiePath(''));
        static::assertSame('/shop/backend/', AdminPaths::getLegacyBackendCookiePath('/shop/'));
    }

    public function testConfiguredPaths(): void
    {
        $paths = new AdminPaths(['path' => 'verwaltung', 'api_path' => 'verwaltung-api']);

        static::assertTrue($paths->isApiRequest('/verwaltung-api/v1/me'));
        static::assertFalse($paths->isApiRequest('/admin-api/v1/me'));
        static::assertTrue($paths->isAdminRequest('/verwaltung/'));
        static::assertFalse($paths->isAdminRequest('/admin/'));
    }

    /**
     * @return iterable<string, array{0: array{path?: string, api_path?: string}}>
     */
    public static function invalidPaths(): iterable
    {
        yield 'reserved backend' => [['api_path' => 'backend']];
        yield 'reserved api' => [['path' => 'api']];
        yield 'reserved source directory' => [['path' => 'admin-app']];
        yield 'slash' => [['path' => 'a/b']];
        yield 'upper case' => [['path' => 'Admin']];
        yield 'dot' => [['api_path' => '..']];
        yield 'empty' => [['path' => '']];
        yield 'same paths' => [['path' => 'x1', 'api_path' => 'x1']];
    }

    /**
     * @param array{path?: string, api_path?: string} $config
     */
    #[DataProvider('invalidPaths')]
    public function testInvalidPathIsRejected(array $config): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminPaths($config);
    }

    /**
     * True if a path can match both routes. Two placeholders at the same place count as a match.
     */
    private static function overlap(Route $first, Route $second): bool
    {
        $a = explode('/', $first->getPath());
        $b = explode('/', $second->getPath());
        if (\count($a) !== \count($b)) {
            return false;
        }
        foreach ($a as $index => $segment) {
            if (!self::segmentsOverlap($first, $segment, $second, $b[$index])) {
                return false;
            }
        }

        return true;
    }

    private static function segmentsOverlap(Route $first, string $a, Route $second, string $b): bool
    {
        $firstIsPlaceholder = str_starts_with($a, '{');
        $secondIsPlaceholder = str_starts_with($b, '{');
        if ($firstIsPlaceholder && $secondIsPlaceholder) {
            return true;
        }
        if (!$firstIsPlaceholder && !$secondIsPlaceholder) {
            return $a === $b;
        }
        [$route, $placeholder, $text] = $firstIsPlaceholder ? [$first, $a, $b] : [$second, $b, $a];
        $requirement = $route->getRequirement(trim($placeholder, '{}')) ?? '.+';

        return preg_match('{^(?:' . $requirement . ')$}D', $text) === 1;
    }
}

/**
 * @internal
 */
final class DuplicateRouteFixture
{
    #[AdminRoute(path: '/same', methods: ['GET'], name: 'one', acl: 'public')]
    public function one(): void
    {
    }

    #[AdminRoute(path: '/same', methods: ['GET'], name: 'two', acl: 'public')]
    public function two(): void
    {
    }
}
