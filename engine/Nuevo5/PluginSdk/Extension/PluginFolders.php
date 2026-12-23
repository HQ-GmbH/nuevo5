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

namespace Nuevo5\PluginSdk\Extension;

use Shopware\Kernel;

/**
 * Directories of the plugins the kernel has loaded (custom/plugins, custom/project), switched on or not.
 */
final class PluginFolders
{
    /**
     * @param array<string, string> $active     directory by name of the plugin
     * @param array<string, string> $inactive
     * @param list<string>          $parents    directories the plugins are in
     * @param string                $projectDir directory of the shop, which the web server delivers
     */
    public function __construct(
        private readonly array $active,
        private readonly array $inactive,
        private readonly array $parents,
        private readonly string $projectDir,
    ) {
    }

    /**
     * @param array<string, string> $pluginDirectories "plugin_directories" of config.php
     */
    public static function ofKernel(Kernel $kernel, array $pluginDirectories, string $projectDir): self
    {
        $active = $inactive = [];
        foreach ($kernel->getPlugins() as $name => $plugin) {
            if ($plugin->isActive()) {
                $active[(string) $name] = $plugin->getPath();
            } else {
                $inactive[(string) $name] = $plugin->getPath();
            }
        }

        return new self($active, $inactive, array_values(array_intersect_key($pluginDirectories, ['ShopwarePlugins' => 1, 'ProjectPlugins' => 1])), $projectDir);
    }

    public function find(string $plugin): ?string
    {
        return $this->active[$plugin] ?? $this->inactive[$plugin] ?? null;
    }

    public function isActive(string $plugin): bool
    {
        return isset($this->active[$plugin]);
    }

    /**
     * @return array<string, string> by name of the plugin
     */
    public function active(): array
    {
        return $this->active;
    }

    /**
     * Address of the files for the browser, relative to the directory of the shop and with a slash at the start and at
     * the end. Null if the plugin is somewhere else.
     *
     * The directory the kernel names has its links resolved. A linked plugin is delivered under the path of the link.
     */
    public function publicPath(string $plugin): ?string
    {
        $root = realpath($this->projectDir);
        foreach ($this->parents as $parent) {
            $parent = realpath($parent);
            if ($root === false || $parent === false || !is_file($parent . '/' . $plugin . '/' . $plugin . '.php')) {
                continue;
            }
            $path = $parent . '/' . $plugin . '/' . ExtensionManifest::DIRECTORY . '/';
            if (!str_starts_with($path, rtrim($root, '/') . '/')) {
                return null;
            }

            return '/' . implode('/', array_map('\rawurlencode', explode('/', substr($path, \strlen(rtrim($root, '/')) + 1))));
        }

        return null;
    }
}
