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

namespace Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch;

use HQGmbHEnterpriseSearch\AdminApi\AclResource;
use Nuevo5\AdminApi\Routing\RouteLoader;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;
use Symfony\Component\Yaml\Yaml;

/**
 * Every Admin API route of the Enterprise Search is documented in Resources/admin-api/openapi.yaml of the plugin and
 * the documentation lists no route that does not exist; the routes follow docs/admin-api/plugins.md.
 */
class OpenApiDocumentationTest extends TestCase
{
    private const DI_FILE = PluginAutoloader::PLUGIN_DIR . '/Resources/services/admin_api.xml';
    private const SERVICES_FILE = PluginAutoloader::PLUGIN_DIR . '/Resources/services.xml';
    private const OPENAPI_FILE = PluginAutoloader::PLUGIN_DIR . '/Resources/admin-api/openapi.yaml';

    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    public function testEveryRouteIsDocumentedAndViceVersa(): void
    {
        $routes = [];
        foreach (self::routes() as $route) {
            $routes[strtolower($route['method']) . ' ' . $route['path']] = $route['name'];
        }

        $documented = [];
        $spec = Yaml::parseFile(self::OPENAPI_FILE);
        static::assertIsArray($spec);
        static::assertSame('3.1.0', $spec['openapi']);
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if ($method === 'parameters') {
                    continue;
                }
                $documented[$method . ' ' . $path] = $operation['operationId'] ?? null;
            }
        }

        static::assertNotEmpty($routes);
        static::assertSame([], array_keys(array_diff_key($routes, $documented)), 'Routes missing in Resources/admin-api/openapi.yaml');
        static::assertSame([], array_keys(array_diff_key($documented, $routes)), 'Resources/admin-api/openapi.yaml lists routes that do not exist');
        foreach ($routes as $key => $name) {
            static::assertSame($name, $documented[$key], sprintf('operationId of "%s" must be the route name', $key));
        }
    }

    public function testRoutesFollowThePluginConventions(): void
    {
        foreach (self::routes() as $route) {
            static::assertStringStartsWith('/v1/plugins/hq-enterprise-search/', $route['path']);
            static::assertStringStartsWith('plugin.hq_enterprise_search.', $route['name']);
            static::assertContains(
                $route['acl'],
                array_map(static fn (string $privilege): string => AclResource::NAME . ':' . $privilege, AclResource::PRIVILEGES),
                sprintf('Route "%s" must need a privilege of the resource %s', $route['name'], AclResource::NAME)
            );
        }
    }

    public function testServicesAreImported(): void
    {
        static::assertStringContainsString('<import resource="services/admin_api.xml" />', (string) file_get_contents(self::SERVICES_FILE));
    }

    /**
     * @return list<array{name: string, method: string, path: string, acl: string, query: list<string>}>
     */
    private static function routes(): array
    {
        $xml = new SimpleXMLElement((string) file_get_contents(self::DI_FILE));
        $xml->registerXPathNamespace('c', 'http://symfony.com/schema/dic/services');
        $classes = [];
        foreach ($xml->xpath('//c:service[c:tag[@name="nuevo5.admin_api.controller"]]') ?: [] as $service) {
            /** @var class-string $class */
            $class = (string) $service['class'];
            $classes[] = $class;
        }

        return RouteLoader::describe(RouteLoader::load($classes));
    }
}
