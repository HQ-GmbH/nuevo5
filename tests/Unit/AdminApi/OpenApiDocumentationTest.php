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

use Nuevo5\Tools\AdminApi\EndpointList;
use Nuevo5\Tools\AdminApi\OpenApiMerger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

require_once __DIR__ . '/../../../tools/admin-api/EndpointList.php';
require_once __DIR__ . '/../../../tools/admin-api/OpenApiMerger.php';

/**
 * Every core route of the Admin API is documented in the OpenAPI part and on the guide page of its module, and the
 * documentation lists no route that does not exist (docs/BACKEND-ARCHITEKTUR.md). docs/admin-api/openapi.yaml is
 * merged from these parts.
 */
class OpenApiDocumentationTest extends TestCase
{
    private const OPENAPI_FILE = AdminApiModules::GUIDE_DIR . '/openapi.yaml';

    public function testMergedFileIsUpToDate(): void
    {
        static::assertTrue(
            (new OpenApiMerger(AdminApiModules::OPENAPI_DIR))->merge() === file_get_contents(self::OPENAPI_FILE),
            'docs/admin-api/openapi.yaml is outdated, run: php tools/admin-api/openapi.php'
        );
    }

    public function testListOfTheGuidePagesIsUpToDate(): void
    {
        $readme = (string) file_get_contents(AdminApiModules::GUIDE_DIR . '/README.md');
        static::assertTrue(
            (new EndpointList(AdminApiModules::IMPORT_FILE, AdminApiModules::GUIDE_DIR))->update($readme) === $readme,
            'The list of modules in docs/admin-api/README.md is outdated, run: php tools/admin-api/openapi.php'
        );
    }

    /**
     * The overview has no state and no links per module, so a planned module gets implemented without a change there.
     */
    public function testOverviewListsExactlyTheModules(): void
    {
        preg_match_all('/^\| `([a-z0-9-]+)` \|/m', (string) file_get_contents(AdminApiModules::OVERVIEW_FILE), $rows);
        $listed = $rows[1];
        sort($listed);
        static::assertSame(AdminApiModules::names(), $listed, 'docs/backend/README.md, section "Module", needs one row per service file');
    }

    public function testPartsAndPagesBelongToModules(): void
    {
        $modules = AdminApiModules::names();
        static::assertSame(
            [],
            array_values(array_diff((new OpenApiMerger(AdminApiModules::OPENAPI_DIR))->modules(), $modules)),
            'OpenAPI parts without a service file of the same name'
        );
        static::assertSame(
            ['README', 'plugins'],
            array_values(array_diff(AdminApiModules::filesIn(AdminApiModules::GUIDE_DIR, 'md'), $modules)),
            'Pages in docs/admin-api/ without a service file of the same name'
        );
    }

    #[DataProvider('modules')]
    public function testEveryRouteIsDocumentedAndViceVersa(string $module): void
    {
        $routes = [];
        foreach (AdminApiModules::routes($module) as $name => [$methodAndPath]) {
            $routes[$methodAndPath] = $name;
        }

        $documented = [];
        $file = AdminApiModules::OPENAPI_DIR . '/' . $module . '.yaml';
        $spec = is_file($file) ? Yaml::parseFile($file) : [];
        static::assertIsArray($spec);
        foreach ($spec['paths'] ?? [] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if ($method === 'parameters') {
                    continue;
                }
                $documented[strtoupper($method) . ' ' . $path] = $operation['operationId'] ?? null;
            }
        }

        $label = sprintf('docs/admin-api/openapi/%s.yaml', $module);
        static::assertSame([], array_keys(array_diff_key($routes, $documented)), 'Routes missing in ' . $label);
        static::assertSame([], array_keys(array_diff_key($documented, $routes)), $label . ' lists routes that do not exist');
        foreach ($routes as $key => $name) {
            static::assertSame($name, $documented[$key], sprintf('operationId of "%s" must be the route name', $key));
        }
    }

    #[DataProvider('modules')]
    public function testEveryRouteHasASectionInTheGuide(string $module): void
    {
        $file = AdminApiModules::GUIDE_DIR . '/' . $module . '.md';
        $guide = "\n" . (is_file($file) ? file_get_contents($file) : '');
        $missing = [];
        foreach (AdminApiModules::routes($module) as [$methodAndPath]) {
            if (!str_contains($guide, sprintf("\n## `%s`", $methodAndPath))) {
                $missing[] = $methodAndPath;
            }
        }
        static::assertSame([], $missing, sprintf('docs/admin-api/%s.md needs a section "## `METHOD path`" for these routes', $module));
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
     * The merged description is a valid document of its own: all references lead to an existing component.
     */
    public function testReferencesOfTheMergedFileExist(): void
    {
        $spec = Yaml::parseFile(self::OPENAPI_FILE);
        static::assertIsArray($spec);
        static::assertSame('3.1.0', $spec['openapi']);
        static::assertNotEmpty($spec['paths']);

        preg_match_all('~\'#/components/(\w+)/(\w+)\'~', (string) file_get_contents(self::OPENAPI_FILE), $references, \PREG_SET_ORDER);
        static::assertNotEmpty($references);
        $missing = [];
        foreach ($references as [, $section, $name]) {
            if (!isset($spec['components'][$section][$name])) {
                $missing[] = $section . '/' . $name;
            }
        }
        static::assertSame([], array_values(array_unique($missing)));
    }

    public function testTagsAreUniqueAndDeclared(): void
    {
        $spec = Yaml::parseFile(self::OPENAPI_FILE);
        static::assertIsArray($spec);
        $declared = array_column($spec['tags'], 'name');
        static::assertSame(array_values(array_unique($declared)), $declared, 'Every tag is declared once');

        $unknown = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                foreach (array_diff($method === 'parameters' ? [] : $operation['tags'] ?? [], $declared) as $tag) {
                    $unknown[] = sprintf('%s %s: %s', strtoupper($method), $path, $tag);
                }
            }
        }
        static::assertSame([], $unknown, 'Tags without a declaration under "tags" in the OpenAPI part of the module');
    }
}
