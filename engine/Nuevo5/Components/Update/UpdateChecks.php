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

namespace Nuevo5\Components\Update;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Plugin\PluginRecords;
use Nuevo5\AdminApi\SystemInfo\FileIntegrity;
use Shopware\Components\Check\MySQLVersionExtractor;

/**
 * What must be right before an update: an error stops it, a warning must be accepted by the user.
 *
 * @phpstan-type Check array{key: string, status: 'ok'|'warning'|'error'|'unknown', params: array<string, int|string>, items: list<string>, more: int}
 */
class UpdateChecks
{
    /**
     * Reserve beside the files of the package, for caches, sessions and orders during the update.
     */
    public const RESERVE_BYTES = 209715200;

    private const MAX_ITEMS = 20;

    /**
     * Directories with code; a link would let the updater write outside of the shop.
     */
    private const CODE = ['_sql', 'bin', 'custom', 'engine', 'recovery', 'themes', 'vendor', 'web'];

    public function __construct(
        private readonly string $rootDir,
        private readonly Connection $connection,
        private readonly PluginRecords $plugins,
        private readonly FileIntegrity $integrity,
        private readonly UpdatePackage $package,
    ) {
    }

    /**
     * @return list<Check>
     */
    public function run(UpdateManifest $manifest, string $installed): array
    {
        $files = $this->package->isDownloaded($manifest) ? $this->package->files($manifest) : [];

        return [
            $this->version($manifest, $installed),
            self::check('php', version_compare(\PHP_VERSION, $manifest->minimumPhp, '>='), ['found' => \PHP_VERSION, 'needed' => $manifest->minimumPhp]),
            $this->database($manifest),
            $this->configuration(),
            $this->linked($files),
            $this->writable($files),
            $this->space($manifest),
            $this->plugins(),
            $this->changedFiles(),
        ];
    }

    /**
     * @param list<Check> $checks
     */
    public static function has(array $checks, string $status): bool
    {
        return \in_array($status, array_column($checks, 'status'), true);
    }

    /**
     * @return Check
     */
    private function version(UpdateManifest $manifest, string $installed): array
    {
        return self::check('version', version_compare($installed, $manifest->minimumVersion, '>='), ['found' => $installed, 'needed' => $manifest->minimumVersion]);
    }

    /**
     * @return Check
     */
    private function database(UpdateManifest $manifest): array
    {
        [$platform, $version] = MySQLVersionExtractor::extract((string) $this->connection->fetchOne('SELECT VERSION()'));
        $needed = $platform === 'mariadb' ? $manifest->minimumMariadb : $manifest->minimumMysql;

        return self::check('database', version_compare($version, $needed, '>='), [
            'name' => $platform === 'mariadb' ? 'MariaDB' : 'MySQL',
            'found' => $version,
            'needed' => $needed,
        ]);
    }

    /**
     * The updater would stop at this file, but only after the shop is closed.
     *
     * @return Check
     */
    private function configuration(): array
    {
        $file = ConfigFile::overriding($this->rootDir);

        return self::check('config', $file === null, $file === null ? [] : ['file' => $file]);
    }

    /**
     * @param list<string> $files empty: only the main directories, until the package is here
     *
     * @return Check
     */
    private function linked(array $files): array
    {
        $directories = array_fill_keys([...self::CODE, 'files', 'files/update', 'files/backup'], true);
        foreach ($files as $file) {
            for ($directory = \dirname($file); $directory !== '.' && !isset($directories[$directory]); $directory = \dirname($directory)) {
                $directories[$directory] = true;
            }
        }
        $links = array_values(array_filter(array_map(strval(...), array_keys($directories)), fn (string $name): bool => is_link($this->rootDir . '/' . $name)));
        sort($links);

        return self::check('linked', $links === [], [], $links);
    }

    /**
     * The updater moves files, so the right to write in the directory counts.
     *
     * @param list<string> $files empty: only the main directories, until the package is here
     *
     * @return Check
     */
    private function writable(array $files): array
    {
        $directories = $files !== [] ? array_unique(array_map(\dirname(...), $files)) : ['.', ...self::CODE];
        $directories[] = 'files';
        $directories[] = 'files/backup';
        $directories[] = 'var';
        $places = [];
        foreach ($directories as $directory) {
            while ($directory !== '.' && !is_dir($this->rootDir . '/' . $directory)) {
                $directory = \dirname($directory);
            }
            $places[$directory] = true;
        }
        $problems = [];
        foreach (array_keys($places) as $directory) {
            if (!is_writable($this->rootDir . '/' . $directory)) {
                $problems[] = (string) $directory;
            }
        }
        sort($problems);

        return self::check('writable', $problems === [], [], $problems);
    }

    /**
     * @return Check
     */
    private function space(UpdateManifest $manifest): array
    {
        $unpacked = $this->package->unpacked($manifest);
        $needed = self::RESERVE_BYTES + $manifest->size - min($manifest->size, $this->package->size($manifest)) + ($unpacked['complete'] ? 0 : $manifest->unpackedSize);
        $free = \function_exists('disk_free_space') ? @disk_free_space($this->rootDir) : false;
        if ($free === false) {
            return ['key' => 'space', 'status' => 'warning', 'params' => ['needed' => $needed], 'items' => [], 'more' => 0];
        }

        return self::check('space', $free >= $needed, ['found' => (int) $free, 'needed' => $needed]);
    }

    /**
     * Whether a plugin works with the new version is not known here, so the user has to ask its manufacturer.
     *
     * @return Check
     */
    private function plugins(): array
    {
        $names = [];
        foreach ($this->plugins->thirdParty() as $plugin) {
            if ($plugin['active']) {
                $names[] = $plugin['label'] !== '' ? $plugin['label'] : $plugin['name'];
            }
        }

        return self::check('plugins', $names === [], ['count' => \count($names)], $names, 'warning');
    }

    /**
     * Changes in files of the shop are lost with the update.
     *
     * @return Check
     */
    private function changedFiles(): array
    {
        $result = $this->integrity->check();
        if (!$result['available']) {
            return ['key' => 'files', 'status' => 'unknown', 'params' => [], 'items' => [], 'more' => 0];
        }
        $changed = array_column(array_filter($result['problems'], static fn (array $problem): bool => $problem['problem'] === 'changed'), 'name');
        $check = self::check('files', $result['changed'] === 0, ['count' => $result['changed']], $changed, 'warning');
        $check['more'] = $result['changed'] - \count($check['items']);

        return $check;
    }

    /**
     * @param array<string, int|string> $params
     * @param list<string>              $items
     * @param 'warning'|'error'         $problem
     *
     * @return Check
     */
    private static function check(string $key, bool $ok, array $params = [], array $items = [], string $problem = 'error'): array
    {
        $shown = \array_slice($items, 0, self::MAX_ITEMS);

        return ['key' => $key, 'status' => $ok ? 'ok' : $problem, 'params' => $params, 'items' => $shown, 'more' => \count($items) - \count($shown)];
    }
}
