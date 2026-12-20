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
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Routing\RouteLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch\PluginAutoloader;
use SimpleXMLElement;

/**
 * The .htaccess of the shop (.htaccess.dist, line 22) does not pass URIs with one of these directory names as a path
 * segment to shopware.php:
 *
 *     RewriteCond %{REQUEST_URI} !(\/(engine|files|templates|themes|web)\/)
 *
 * Apache answers such a request itself with 404. The .htaccess of an existing shop is not replaced by an update, so
 * no Admin API path and no configurable admin path may use these segments.
 */
class RoutePathSegmentsTest extends TestCase
{
    private const BLOCKED = ['engine', 'files', 'templates', 'themes', 'web'];

    private const HTACCESS_FILE = __DIR__ . '/../../../.htaccess.dist';

    /**
     * Admin API controllers of the core and of the bundled plugins.
     */
    private const DI_FILES = [
        __DIR__ . '/../../../engine/Shopware/Components/DependencyInjection/admin-api.xml',
        PluginAutoloader::PLUGIN_DIR . '/Resources/services/admin_api.xml',
    ];

    public function testBlockedSegmentsMatchTheHtaccess(): void
    {
        static::assertStringContainsString(
            'RewriteCond %{REQUEST_URI} !(\/(' . implode('|', self::BLOCKED) . ')\/)',
            (string) file_get_contents(self::HTACCESS_FILE)
        );
    }

    public function testNoRouteUsesASegmentTheHtaccessBlocks(): void
    {
        PluginAutoloader::register();
        $routes = RouteLoader::describe(RouteLoader::load(self::controllers()));
        static::assertGreaterThan(200, \count($routes));

        $blocked = [];
        foreach ($routes as $route) {
            $segments = array_intersect(explode('/', $route['path']), self::BLOCKED);
            if ($segments !== []) {
                $blocked[] = $route['method'] . ' ' . $route['path'];
            }
        }
        static::assertSame([], $blocked, 'Apache answers these paths with 404, see .htaccess.dist.');
    }

    #[DataProvider('blockedSegments')]
    public function testAdminPathsRejectBlockedSegments(string $segment): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminPaths(['api_path' => $segment]);
    }

    #[DataProvider('blockedSegments')]
    public function testAdminAppPathRejectsBlockedSegments(string $segment): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminPaths(['path' => $segment]);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function blockedSegments(): iterable
    {
        foreach (self::BLOCKED as $segment) {
            yield $segment => [$segment];
        }
    }

    /**
     * @return list<class-string>
     */
    private static function controllers(): array
    {
        $classes = [];
        foreach (self::DI_FILES as $file) {
            $xml = new SimpleXMLElement((string) file_get_contents($file));
            $xml->registerXPathNamespace('c', 'http://symfony.com/schema/dic/services');
            foreach ($xml->xpath('//c:service[c:tag[@name="nuevo5.admin_api.controller"]]') ?: [] as $service) {
                /** @var class-string $class */
                $class = (string) $service['class'];
                $classes[] = $class;
            }
        }

        return $classes;
    }
}
