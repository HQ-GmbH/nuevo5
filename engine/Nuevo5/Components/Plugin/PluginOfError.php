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

namespace Nuevo5\Components\Plugin;

use Throwable;

/**
 * Names the third-party plugin an error comes from, by the files that were running (docs/backend/plugin-management.md).
 */
final class PluginOfError
{
    /**
     * @param array<string, string> $directories "plugin_directories" of config.php
     */
    public function __construct(private readonly array $directories)
    {
    }

    /**
     * @param bool $withCallers also if the code of the plugin only called the code that failed
     */
    public function find(Throwable $error, bool $withCallers): ?string
    {
        if ($error instanceof PluginNotLoadableError) {
            return $error->getPlugin();
        }
        $files = [$error->getFile()];
        if ($withCallers) {
            array_push($files, ...array_column($error->getTrace(), 'file'));
        }
        foreach ($files as $file) {
            $plugin = $this->ofFile($file);
            if ($plugin !== null) {
                return $plugin;
            }
        }

        return null;
    }

    public function ofFile(string $file): ?string
    {
        foreach ($this->directories as $source => $directory) {
            // Plugins of the old style are one level deeper: Community/Frontend/<name>
            $isNewStyle = \in_array($source, ['ShopwarePlugins', 'ProjectPlugins'], true);
            foreach (array_unique([rtrim($directory, '/'), (string) realpath($directory)]) as $base) {
                if ($source === 'Default' || $base === '' || !str_starts_with($file, $base . '/')) {
                    continue;
                }
                $parts = explode('/', substr($file, \strlen($base) + 1));
                $level = $isNewStyle ? 0 : 1;
                // The last part is the file
                if (\count($parts) > $level + 1) {
                    return $parts[$level];
                }
            }
        }

        return null;
    }
}
