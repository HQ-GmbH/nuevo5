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

use Shopware\Components\Plugin\XmlReader\XmlPluginReader;
use Throwable;

/**
 * Which plugins need which, from the <requiredPlugins> of plugin.xml.
 *
 * @phpstan-import-type Record from PluginRecords
 */
final class PluginDependencies
{
    public function __construct(private readonly PluginRecords $records, private readonly PluginDirectories $directories)
    {
    }

    /**
     * @param Record $plugin
     *
     * @return list<array{name: string, label: string|null, minVersion: string|null, maxVersion: string|null, installed: bool, active: bool, version: string|null}>
     */
    public function requires(array $plugin): array
    {
        $result = [];
        foreach ($this->read($plugin) as $required) {
            // Also a plugin of the shop itself that cannot be switched on or off
            $other = $this->records->find($required['pluginName'], false);
            $result[] = [
                'name' => $required['pluginName'],
                'label' => $other['label'] ?? null,
                'minVersion' => $required['minVersion'],
                'maxVersion' => $required['maxVersion'],
                'installed' => $other['installed'] ?? false,
                'active' => $other['active'] ?? false,
                'version' => $other['version'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Active plugins that stop working without this one.
     *
     * @return list<array{name: string, label: string}>
     */
    public function requiredBy(string $name): array
    {
        $result = [];
        foreach ($this->records->active() as $plugin) {
            if (\in_array($name, array_column($this->read($plugin), 'pluginName'), true)) {
                $result[] = ['name' => $plugin['name'], 'label' => $plugin['label']];
            }
        }

        return $result;
    }

    /**
     * @param Record $plugin
     *
     * @return list<array{pluginName: string, minVersion: string|null, maxVersion: string|null}>
     */
    private function read(array $plugin): array
    {
        $file = $this->directories->path($plugin['namespace'], $plugin['source'], $plugin['name']) . '/plugin.xml';
        if (!PluginDirectories::isNewStyle($plugin['namespace']) || !is_file($file)) {
            return [];
        }
        try {
            $required = (new XmlPluginReader())->read($file)['requiredPlugins'] ?? [];
        } catch (Throwable) {
            return [];
        }

        return array_values(array_map(static fn (array $entry): array => [
            'pluginName' => (string) ($entry['pluginName'] ?? ''),
            'minVersion' => isset($entry['minVersion']) ? (string) $entry['minVersion'] : null,
            'maxVersion' => isset($entry['maxVersion']) ? (string) $entry['maxVersion'] : null,
        ], \is_array($required) ? $required : []));
    }
}
