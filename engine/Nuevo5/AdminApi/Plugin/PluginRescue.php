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

namespace Nuevo5\AdminApi\Plugin;

use Nuevo5\AdminApi\Cache\CacheCleaner;

/**
 * Switches plugins off when their code stops the shop. Runs none of it: these requests and the console command
 * nuevo5:plugin:rescue start the shop without third-party plugins (Shopware\Kernel::bootWithoutPlugins()).
 *
 * @phpstan-import-type Record from PluginRecords
 */
final class PluginRescue
{
    /**
     * Caches that contain subscribers, settings or generated classes of the plugin.
     */
    private const CACHES = [CacheCleaner::CONFIG, CacheCleaner::TEMPLATE, CacheCleaner::HTTP, CacheCleaner::PROXY];

    public function __construct(
        private readonly PluginRecords $records,
        private readonly PluginDirectories $directories,
        private readonly CacheCleaner $caches,
    ) {
    }

    /**
     * Third-party plugins, the last changed first, also those in the plugin directories the shop has not read yet.
     *
     * @return list<array{name: string, label: string, version: string|null, active: bool, installed: bool, changedAt: string|null, filesPresent: bool, previousVersion: string|null, writable: bool}>
     */
    public function plugins(): array
    {
        $plugins = [];
        foreach ($this->records->thirdParty(false) as $plugin) {
            $place = [$plugin['namespace'], $plugin['source'], $plugin['name']];
            $plugins[] = [
                'name' => $plugin['name'],
                'label' => $plugin['label'],
                'version' => $plugin['version'],
                'active' => $plugin['active'],
                'installed' => $plugin['installed'],
                'changedAt' => $plugin['updatedAt'] ?? $plugin['installedAt'],
                'filesPresent' => is_dir((string) $this->directories->path(...$place)),
                'previousVersion' => $this->directories->previousVersion(...$place),
                'writable' => $this->directories->isWritable(...$place),
            ];
        }
        $known = array_map(strtolower(...), array_column($plugins, 'name'));
        foreach ($this->directories->unknown($known) as $place) {
            array_unshift($plugins, [
                'name' => $place['name'],
                'label' => $place['name'],
                'version' => null,
                'active' => false,
                'installed' => false,
                'changedAt' => null,
                'filesPresent' => true,
                'previousVersion' => null,
                'writable' => $this->directories->isWritable($place['namespace'], $place['source'], $place['name']),
            ]);
        }

        return $plugins;
    }

    /**
     * @return array{namespace: string, source: string, id: int|null}|null null: not a third-party plugin of this shop
     */
    public function find(string $name): ?array
    {
        $plugin = $this->records->find($name, false);
        if ($plugin !== null) {
            return $plugin['source'] === 'Default' ? null : ['namespace' => $plugin['namespace'], 'source' => $plugin['source'], 'id' => $plugin['id']];
        }
        foreach ($this->directories->find($name) as $place) {
            if ($place['name'] === $name && $place['source'] !== 'Default') {
                return ['namespace' => $place['namespace'], 'source' => $place['source'], 'id' => null];
            }
        }

        return null;
    }

    /**
     * @param array{namespace: string, source: string, id: int|null} $plugin
     */
    public function deactivate(array $plugin): void
    {
        if ($plugin['id'] !== null) {
            $this->records->forceInactive($plugin['id']);
        }
        $this->clearCaches();
    }

    public function clearCaches(): void
    {
        $this->caches->clear(self::CACHES);
    }

    /**
     * The shop loads the main file of every plugin directory, also of plugins that are switched off. If that file is
     * broken, only its files can go: back to the files before the last upload, or out of the plugin directory.
     *
     * @param array{namespace: string, source: string, id: int|null} $plugin
     *
     * @return 'moved'|'restored'
     */
    public function withdraw(array $plugin, string $name): string
    {
        if ($this->directories->previousVersion($plugin['namespace'], $plugin['source'], $name) !== null) {
            $this->directories->restore($plugin['namespace'], $plugin['source'], $name);
            $result = 'restored';
        } else {
            $this->directories->withdraw($plugin['namespace'], $plugin['source'], $name);
            $result = 'moved';
        }
        $this->records->forgetUpdate($name);
        $this->deactivate($plugin);

        return $result;
    }

    /**
     * Safe mode without the code of the plugins.
     *
     * @return list<string> names of the plugins that were active
     */
    public function deactivateAll(): array
    {
        $names = [];
        foreach ($this->records->thirdParty() as $plugin) {
            if ($plugin['active']) {
                $this->records->setSafeMode($plugin['id'], true);
                $this->records->forceInactive($plugin['id']);
                $names[] = $plugin['name'];
            }
        }
        $this->clearCaches();

        return $names;
    }
}
