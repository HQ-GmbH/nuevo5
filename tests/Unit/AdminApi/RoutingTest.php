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
    /**
     * Pairs "first.route and second.route" that share no request although the check cannot see it: two placeholders at
     * the same place with requirements that exclude each other.
     */
    private const SEPARATE_ROUTES = [];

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
        static::assertSame(
            [],
            array_values(array_diff($overlaps, self::SEPARATE_ROUTES)),
            'Fixed text against a placeholder: add a requirement, e.g. requirements: [\'id\' => \'[1-9][0-9]{0,9}\']. '
            . 'Two placeholders at the same place: use a fixed segment to tell the routes apart, or add the pair to '
            . 'SEPARATE_ROUTES if the requirements exclude each other'
        );
        static::assertSame([], array_values(array_diff(self::SEPARATE_ROUTES, $overlaps)), 'Pairs in SEPARATE_ROUTES that are not needed');
    }

    /**
     * {@see overlap()} compares segment by segment, so a placeholder must not match a slash.
     */
    public function testPlaceholdersMatchOneSegment(): void
    {
        $found = [];
        foreach (RouteLoader::load(AdminApiModules::controllers())->all() as $name => $route) {
            foreach ($route->getRequirements() as $placeholder => $requirement) {
                if (preg_match('{^(?:' . $requirement . ')$}D', 'a/b') === 1 || preg_match('{^(?:' . $requirement . ')$}D', '1/1') === 1) {
                    $found[] = $name . ': ' . $placeholder;
                }
            }
        }
        static::assertSame([], $found);
    }

    /**
     * @param array<string, string> $firstRequirements
     * @param array<string, string> $secondRequirements
     */
    #[DataProvider('routePairs')]
    public function testOverlappingRoutesAreFound(bool $expected, string $first, string $second, array $firstRequirements = [], array $secondRequirements = []): void
    {
        $a = new Route($first, [], $firstRequirements);
        $b = new Route($second, [], $secondRequirements);

        static::assertSame($expected, self::overlap($a, $b));
        static::assertSame($expected, self::overlap($b, $a));
    }

    /**
     * @return iterable<string, array{0: bool, 1: string, 2: string, 3?: array<string, string>, 4?: array<string, string>}>
     */
    public static function routePairs(): iterable
    {
        $number = ['id' => '[0-9]+'];

        yield 'placeholder and text' => [true, '/v1/items/{id}', '/v1/items/schema'];
        yield 'placeholders at different places' => [true, '/v1/items/{id}', '/v1/{type}/schema'];
        yield 'different length' => [false, '/v1/items/{id}', '/v1/items/{id}/files'];
        yield 'different text' => [false, '/v1/items/{id}/files', '/v1/items/{id}/notes'];
        yield 'requirement excludes the text' => [false, '/v1/items/{id}', '/v1/items/schema', $number];
        yield 'requirement matches the text' => [true, '/v1/items/{id}', '/v1/items/1', $number];
        yield 'placeholder after text' => [true, '/v1/items/x-{id}', '/v1/items/x-1', $number];
        yield 'placeholder after other text' => [false, '/v1/items/x-{id}', '/v1/items/y-1', $number];
        yield 'placeholder before text' => [true, '/v1/items/{id}.csv', '/v1/items/1.csv', $number];
        yield 'placeholder before other text' => [false, '/v1/items/{id}.csv', '/v1/items/schema', $number];
        yield 'two placeholders in a segment' => [true, '/v1/items/{id}.{format}', '/v1/items/1.csv', $number];
        yield 'two placeholders' => [true, '/v1/items/{id}', '/v1/items/{key}', $number];
        yield 'placeholders with different beginnings' => [false, '/v1/items/x-{id}', '/v1/items/y-{id}'];
        yield 'placeholders with different ends' => [false, '/v1/items/{id}.csv', '/v1/items/{id}.pdf'];
        yield 'one beginning contains the other' => [true, '/v1/items/x{id}', '/v1/items/x-{id}'];
        yield 'excluding requirements count as overlap' => [true, '/v1/items/{id}', '/v1/items/{key}', $number, ['key' => '[a-z]+']];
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
     * True if a path can match both routes. Two segments with placeholders count as a match unless their fixed
     * beginnings or ends differ: whether two requirements exclude each other is not decided here.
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
        $firstIsFixed = !str_contains($a, '{');
        $secondIsFixed = !str_contains($b, '{');
        if ($firstIsFixed && $secondIsFixed) {
            return $a === $b;
        }
        if ($firstIsFixed || $secondIsFixed) {
            [$route, $segment, $text] = $firstIsFixed ? [$second, $b, $a] : [$first, $a, $b];

            return preg_match((new Route('/' . $segment, [], $route->getRequirements()))->compile()->getRegex(), '/' . $text) === 1;
        }

        $beginnings = [explode('{', $a, 2)[0], explode('{', $b, 2)[0]];
        $ends = [strrev(explode('}', strrev($a), 2)[0]), strrev(explode('}', strrev($b), 2)[0])];

        return (str_starts_with($beginnings[0], $beginnings[1]) || str_starts_with($beginnings[1], $beginnings[0]))
            && (str_ends_with($ends[0], $ends[1]) || str_ends_with($ends[1], $ends[0]));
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
