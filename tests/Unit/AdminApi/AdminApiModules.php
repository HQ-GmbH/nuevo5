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

use Nuevo5\AdminApi\Routing\RouteLoader;
use SimpleXMLElement;

/**
 * Modules of the Admin API (docs/backend/README.md): every module has its own service file, route table, OpenAPI part
 * and guide page. The tests read them all, so a new module only adds files.
 */
final class AdminApiModules
{
    public const IMPORT_FILE = self::SERVICE_DIR . '.xml';
    public const SERVICE_DIR = __DIR__ . '/../../../engine/Shopware/Components/DependencyInjection/admin-api';
    public const ROUTE_DIR = __DIR__ . '/routes';
    public const OPENAPI_DIR = __DIR__ . '/../../../docs/admin-api/openapi';
    public const GUIDE_DIR = __DIR__ . '/../../../docs/admin-api';
    public const OVERVIEW_FILE = __DIR__ . '/../../../docs/backend/README.md';

    /**
     * Names of all service files, also of those without services.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return self::filesIn(self::SERVICE_DIR, 'xml');
    }

    /**
     * @return list<string> file names without extension, sorted
     */
    public static function filesIn(string $directory, string $extension): array
    {
        return array_map(
            static fn (string $file): string => basename($file, '.' . $extension),
            glob($directory . '/*.' . $extension) ?: []
        );
    }

    /**
     * Imports of admin-api.xml, in their order.
     *
     * @return list<string>
     */
    public static function imports(): array
    {
        $imports = [];
        foreach (self::xpath(self::IMPORT_FILE, '//c:import') as $import) {
            $imports[] = (string) $import['resource'];
        }

        return $imports;
    }

    /**
     * Controllers of one module or of all modules of the core.
     *
     * @return list<class-string>
     */
    public static function controllers(?string $module = null): array
    {
        $classes = [];
        foreach ($module === null ? self::names() : [$module] as $name) {
            $classes = array_merge($classes, self::controllersOf(self::SERVICE_DIR . '/' . $name . '.xml'));
        }

        return $classes;
    }

    /**
     * @return list<class-string> controllers registered in a service file, also of a plugin
     */
    public static function controllersOf(string $file): array
    {
        $classes = [];
        foreach (self::xpath($file, '//c:service[c:tag[@name="nuevo5.admin_api.controller"]]') as $service) {
            /** @var class-string $class */
            $class = (string) $service['class'];
            $classes[] = $class;
        }

        return $classes;
    }

    /**
     * Routes the controllers of a module declare, in the form of the route tables.
     *
     * @return array<string, array{0: string, 1: string}> route name => [method and path, privilege], sorted by name
     */
    public static function routes(string $module): array
    {
        $routes = [];
        foreach (RouteLoader::describe(RouteLoader::load(self::controllers($module))) as $route) {
            $key = isset($routes[$route['name']]) ? $route['name'] . ' ' . $route['method'] : $route['name'];
            $routes[$key] = [$route['method'] . ' ' . $route['path'], $route['acl']];
        }
        ksort($routes);

        return $routes;
    }

    /**
     * Route table of a module (routes/<module>.php), sorted by name; empty without a table.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function expectedRoutes(string $module): array
    {
        $file = self::ROUTE_DIR . '/' . $module . '.php';
        if (!is_file($file)) {
            return [];
        }
        /** @var array<string, array{0: string, 1: string}> $routes */
        $routes = require $file;
        ksort($routes);

        return $routes;
    }

    /**
     * @return array<SimpleXMLElement>
     */
    private static function xpath(string $file, string $expression): array
    {
        $xml = new SimpleXMLElement((string) file_get_contents($file));
        $xml->registerXPathNamespace('c', 'http://symfony.com/schema/dic/services');

        return $xml->xpath($expression) ?: [];
    }
}
