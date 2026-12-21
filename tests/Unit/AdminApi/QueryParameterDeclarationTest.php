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
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Controller\OrderDocumentController;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Routing\RouteLoader;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch\PluginAutoloader;
use SimpleXMLElement;
use Symfony\Component\Yaml\Yaml;

/**
 * Every Admin API route declares exactly the query parameters its code reads (AdminRoute "query"), and the
 * OpenAPI documentation lists the same ones. Unknown parameters are rejected with 400, so a parameter that is
 * read but not declared would never arrive.
 */
class QueryParameterDeclarationTest extends TestCase
{
    private const PLUGIN_DI_FILE = PluginAutoloader::PLUGIN_DIR . '/Resources/services/admin_api.xml';
    private const PLUGIN_OPENAPI_FILE = PluginAutoloader::PLUGIN_DIR . '/Resources/admin-api/openapi.yaml';
    private const CORE_OPENAPI_FILE = __DIR__ . '/../../../docs/admin-api/openapi.yaml';

    /**
     * Routes whose code the scanner cannot read completely, with the reason. Their declaration is checked by the
     * documentation and by functional tests.
     */
    private const NOT_SCANNABLE = [
        // Reads all parameters and checks them against its list of document options
        'orders.documents.preview' => OrderDocumentController::class . '::preview: reads all query parameters',
    ];

    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    public function testDeclarationMatchesTheCode(): void
    {
        $scanner = new QueryParameterScanner();
        $routes = RouteLoader::load(self::controllers());
        static::assertNotEmpty($routes->all());

        foreach ($routes->all() as $name => $route) {
            $declared = RouteLoader::query($route);
            sort($declared);
            $found = $scanner->scan((string) $route->getDefault(RouteLoader::ATTR_CONTROLLER), (string) $route->getDefault(RouteLoader::ATTR_METHOD));

            if (isset(self::NOT_SCANNABLE[$name])) {
                static::assertSame([self::NOT_SCANNABLE[$name]], $found['problems'], sprintf('Route "%s"', $name));
                static::assertSame([], array_diff($found['parameters'], $declared), sprintf('Route "%s" reads undeclared query parameters', $name));
                continue;
            }

            static::assertSame([], $found['problems'], sprintf(
                'Route "%s": the test cannot see which query parameters are read. Read them with $request->query->get(\'name\') or extend QueryParameterScanner.',
                $name
            ));
            static::assertSame($found['parameters'], $declared, sprintf(
                'Route "%s": "query" in #[AdminRoute] must list exactly the query parameters the code reads',
                $name
            ));
        }
    }

    public function testDeclarationMatchesTheDocumentation(): void
    {
        $routes = RouteLoader::load(self::controllers());
        $checked = 0;
        foreach ([self::CORE_OPENAPI_FILE => 'docs/admin-api/openapi.yaml', self::PLUGIN_OPENAPI_FILE => 'the OpenAPI file of the plugin'] as $file => $label) {
            $spec = Yaml::parseFile($file);
            static::assertIsArray($spec);
            foreach ($spec['paths'] as $path => $operations) {
                $common = $operations['parameters'] ?? [];
                foreach ($operations as $method => $operation) {
                    if ($method === 'parameters') {
                        continue;
                    }
                    $documented = [];
                    foreach (array_merge($common, $operation['parameters'] ?? []) as $parameter) {
                        if (isset($parameter['$ref'])) {
                            $parameter = $spec['components']['parameters'][substr($parameter['$ref'], \strlen('#/components/parameters/'))];
                        }
                        if ($parameter['in'] === 'query') {
                            $documented[] = $parameter['name'];
                        }
                    }
                    sort($documented);

                    $route = $routes->get((string) $operation['operationId']);
                    static::assertNotNull($route, sprintf('%s %s: unknown operationId', $method, $path));
                    $declared = RouteLoader::query($route);
                    sort($declared);
                    static::assertSame($declared, $documented, sprintf('%s %s: query parameters in %s', $method, $path, $label));
                    ++$checked;
                }
            }
        }
        static::assertSame(\count($routes->all()), $checked, 'every route is documented once');
    }

    public function testScannerFindsEveryWayOfReading(): void
    {
        $scanner = new QueryParameterScanner();
        $list = ['after', 'filter', 'limit', 'page', 'q', 'sort'];

        static::assertSame(['parameters' => ['a', 'b', 'c', 'd'], 'problems' => []], $scanner->scan(QueryParameterScannerFixture::class, 'direct'));
        static::assertSame(['parameters' => ['after', 'e', 'f', 'filter', 'limit', 'page', 'q', 'sort'], 'problems' => []], $scanner->scan(QueryParameterScannerFixture::class, 'helpers'));
        static::assertSame(['parameters' => $list, 'problems' => []], $scanner->scan(QueryParameterScannerFixture::class, 'factory'));

        $fixture = QueryParameterScannerFixture::class;
        static::assertSame([$fixture . '::everything: reads all query parameters'], $scanner->scan($fixture, 'everything')['problems']);
        static::assertSame([$fixture . '::chained: cannot follow ->parse()'], $scanner->scan($fixture, 'chained')['problems']);
        static::assertSame([$fixture . '::computed: query parameter with a computed name ($name)'], $scanner->scan($fixture, 'computed')['problems']);
    }

    public function testAttributeValidatesTheNames(): void
    {
        $route = new AdminRoute('/x', ['GET'], 'x', 'authenticated', query: ['q', 'filter']);
        static::assertSame(['q', 'filter'], $route->query);
        static::assertSame([], (new AdminRoute('/x', ['GET'], 'x', 'authenticated'))->query);

        foreach ([['filter[name]'], ['q', 'q'], [''], ['1st']] as $query) {
            try {
                new AdminRoute('/x', ['GET'], 'x', 'authenticated', query: $query);
                static::fail('accepted ' . json_encode($query));
            } catch (InvalidArgumentException) {
                static::addToAssertionCount(1);
            }
        }
    }

    public function testProblemListsUnknownAndAllowedParameters(): void
    {
        $problem = ProblemException::unknownQueryParameters(['search'], ['q', 'limit'])->toArray();

        static::assertSame([
            'type' => 'about:blank',
            'title' => 'Bad Request',
            'status' => 400,
            'detail' => 'Unknown query parameter(s): search. Allowed: q, limit.',
            'unknownParameters' => ['search'],
            'allowedParameters' => ['q', 'limit'],
        ], $problem);
        static::assertSame(
            'Unknown query parameter(s): _. This route accepts no query parameters.',
            ProblemException::unknownQueryParameters(['_'], [])->toArray()['detail']
        );
    }

    /**
     * Controllers of the core and of the Enterprise Search plugin.
     *
     * @return list<class-string>
     */
    private static function controllers(): array
    {
        $classes = OpenApiDocumentationTest::coreControllers();
        $xml = new SimpleXMLElement((string) file_get_contents(self::PLUGIN_DI_FILE));
        $xml->registerXPathNamespace('c', 'http://symfony.com/schema/dic/services');
        foreach ($xml->xpath('//c:service[c:tag[@name="nuevo5.admin_api.controller"]]') ?: [] as $service) {
            /** @var class-string $class */
            $class = (string) $service['class'];
            $classes[] = $class;
        }

        return $classes;
    }
}
