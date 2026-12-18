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

namespace Shopware\Tests\Unit\PluginMigration;

use Nuevo5\PluginMigration\Report\TextRenderer;
use Nuevo5\PluginMigration\Scanner\PluginScanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The plugins shipped in custom/project must pass the plugin migration check without any finding,
 * the same check that `bin/console nuevo5:plugin:migrate:check` runs for uploaded plugins.
 */
class BundledPluginsCompatibilityTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function bundledPlugins(): iterable
    {
        $base = \dirname(__DIR__, 3) . '/custom/project';
        foreach (scandir($base) ?: [] as $entry) {
            if ($entry[0] === '.' || !is_dir($base . '/' . $entry) || !is_file($base . '/' . $entry . '/plugin.xml')) {
                continue;
            }
            yield $entry => [$base . '/' . $entry];
        }
    }

    public function testEnterpriseSearchIsBundled(): void
    {
        static::assertArrayHasKey('HQGmbHEnterpriseSearch', iterator_to_array(self::bundledPlugins()));
    }

    #[DataProvider('bundledPlugins')]
    public function testBundledPluginHasNoMigrationFindings(string $directory): void
    {
        $report = PluginScanner::createDefault()->scan($directory);

        static::assertTrue($report->complete, 'The scan of ' . basename($directory) . ' is incomplete.');
        static::assertSame([], $report->findings, (new TextRenderer())->render($report));
    }
}
