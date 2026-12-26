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

namespace Nuevo5\Components\Config\Secret;

use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;

/**
 * extension.json of every kind of plugin, switched on or not: those of custom/plugins and custom/project and those with
 * a Bootstrap.php below engine/Shopware/Plugins. Only for what the file says about credentials; an extension of the
 * backend is not possible for the second kind.
 */
final class PluginManifests
{
    /**
     * @var array<string, ExtensionManifest|null>
     */
    private array $manifests = [];

    /**
     * @param array<string, string> $directories "plugin_directories" of config.php
     */
    public function __construct(
        private readonly ExtensionRegistry $extensions,
        private readonly Connection $connection,
        private readonly array $directories,
    ) {
    }

    /**
     * Null if the plugin has no such file.
     */
    public function of(string $plugin): ?ExtensionManifest
    {
        $manifest = $this->extensions->manifest($plugin);
        if ($manifest !== null) {
            return $manifest;
        }
        if (!\array_key_exists($plugin, $this->manifests)) {
            $this->manifests[$plugin] = $this->readLegacy($plugin);
        }

        return $this->manifests[$plugin];
    }

    /**
     * Installed plugins that state they keep encrypted values in tables of their own, switched on or not.
     *
     * @return list<string>
     */
    public function storingSecrets(): array
    {
        $plugins = array_map(strval(...), $this->connection->fetchFirstColumn('SELECT name FROM s_core_plugins WHERE installation_date IS NOT NULL ORDER BY name'));

        return array_values(array_filter(array_unique($plugins), fn (string $plugin): bool => $this->of($plugin)?->storesSecrets === true));
    }

    private function readLegacy(string $plugin): ?ExtensionManifest
    {
        $rows = $this->connection->fetchAllAssociative("SELECT namespace, source FROM s_core_plugins WHERE name = ? AND namespace IN ('Core', 'Frontend', 'Backend')", [$plugin]);
        foreach ($rows as $row) {
            $directory = $this->directories[(string) $row['source']] ?? null;
            $manifest = $directory === null ? null : ExtensionManifest::read(rtrim($directory, '/') . '/' . $row['namespace'] . '/' . $plugin);
            if ($manifest !== null) {
                return $manifest;
            }
        }

        return null;
    }
}
