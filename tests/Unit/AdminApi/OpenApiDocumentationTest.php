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
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;
use Symfony\Component\Yaml\Yaml;

/**
 * Every core route of the Admin API is documented in docs/admin-api/openapi.yaml and the human-readable
 * guide, and the documentation lists no route that does not exist (docs/BACKEND-ARCHITEKTUR.md).
 */
class OpenApiDocumentationTest extends TestCase
{
    private const DI_FILE = __DIR__ . '/../../../engine/Shopware/Components/DependencyInjection/admin-api.xml';
    private const OPENAPI_FILE = __DIR__ . '/../../../docs/admin-api/openapi.yaml';
    private const GUIDE_FILE = __DIR__ . '/../../../docs/admin-api/README.md';

    public function testEveryRouteIsDocumentedAndViceVersa(): void
    {
        $routes = [];
        foreach (RouteLoader::describe(RouteLoader::load(self::coreControllers())) as $route) {
            $routes[strtolower($route['method']) . ' ' . $route['path']] = $route['name'];
        }

        $documented = [];
        $spec = Yaml::parseFile(self::OPENAPI_FILE);
        static::assertIsArray($spec);
        static::assertSame('3.1.0', $spec['openapi']);
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $documented[$method . ' ' . $path] = $operation['operationId'] ?? null;
            }
        }

        static::assertNotEmpty($routes);
        static::assertSame([], array_keys(array_diff_key($routes, $documented)), 'Routes missing in docs/admin-api/openapi.yaml');
        static::assertSame([], array_keys(array_diff_key($documented, $routes)), 'docs/admin-api/openapi.yaml lists routes that do not exist');
        foreach ($routes as $key => $name) {
            static::assertSame($name, $documented[$key], sprintf('operationId of "%s" must be the route name', $key));
        }
    }

    public function testEveryRouteHasASectionInTheGuide(): void
    {
        $guide = (string) file_get_contents(self::GUIDE_FILE);
        foreach (RouteLoader::describe(RouteLoader::load(self::coreControllers())) as $route) {
            static::assertStringContainsString(
                sprintf('### `%s %s`', $route['method'], $route['path']),
                $guide,
                'docs/admin-api/README.md needs a section for this route'
            );
        }
    }

    /**
     * @return list<class-string>
     */
    public static function coreControllers(): array
    {
        $xml = new SimpleXMLElement((string) file_get_contents(self::DI_FILE));
        $xml->registerXPathNamespace('c', 'http://symfony.com/schema/dic/services');
        $classes = [];
        foreach ($xml->xpath('//c:service[c:tag[@name="nuevo5.admin_api.controller"]]') ?: [] as $service) {
            /** @var class-string $class */
            $class = (string) $service['class'];
            $classes[] = $class;
        }

        return $classes;
    }
}
