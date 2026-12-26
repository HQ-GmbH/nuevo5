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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use Doctrine\DBAL\Connection;
use FilesystemIterator;
use Nuevo5\AdminApi\Plugin\PluginDirectories;
use Nuevo5\AdminApi\Plugin\PluginRecords;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\PluginMigration\Scanner\BackendControllers;
use Nuevo5\PluginMigration\Scanner\PluginScanner;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Controllers of active plugins for which the shop knows no right (docs/plugins/sicherheit.md). Reads the code only, the
 * plugins keep their behaviour.
 */
final class PluginControllers
{
    /**
     * Larger files hold data, not controllers
     */
    private const MAX_BYTES = 1048576;

    public function __construct(
        private readonly PluginRecords $records,
        private readonly PluginDirectories $directories,
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return iterable<CheckFinding>
     */
    public function findings(): iterable
    {
        $resources = null;
        foreach ($this->records->thirdParty() as $plugin) {
            if (!$plugin['installed'] || !$plugin['active']) {
                continue;
            }
            $path = $this->directories->path($plugin['namespace'], $plugin['source'], $plugin['name']);
            if ($path === null) {
                continue;
            }
            $resources ??= array_map(strval(...), $this->connection->fetchFirstColumn('SELECT name FROM s_core_acl_resources'));
            $files = self::files($path);
            foreach (BackendControllers::ofInstalledPlugin($files['php'], $files['xml'], $resources) as $code => $controllers) {
                foreach ($controllers as $controller) {
                    yield new CheckFinding(
                        mb_substr($code . '-' . $plugin['id'] . '-' . substr(hash('sha256', $controller['name']), 0, 12), 0, Acknowledgements::MAX_REASON),
                        $code === 'backend' ? Severity::Warning : Severity::Hint,
                        $code,
                        label: ($plugin['label'] !== '' ? $plugin['label'] : $plugin['name']) . ' → ' . $controller['name']
                    );
                }
            }
        }
    }

    /**
     * Code and XML files of the plugin without packages of others.
     *
     * @return array{php: array<string, string>, xml: array<string, string>}
     */
    private static function files(string $directory): array
    {
        $contents = ['php' => [], 'xml' => []];
        $own = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $file): bool => !$file->isDir() || !\in_array($file->getFilename(), PluginScanner::THIRD_PARTY_DIRECTORIES, true)
        );
        foreach (new RecursiveIteratorIterator($own, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD) as $file) {
            $extension = $file instanceof SplFileInfo ? strtolower($file->getExtension()) : '';
            if (isset($contents[$extension]) && $file->isFile() && $file->isReadable() && $file->getSize() <= self::MAX_BYTES) {
                $contents[$extension][substr($file->getPathname(), \strlen($directory) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }
        ksort($contents['php']);

        return $contents;
    }
}
