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

namespace Nuevo5\Components\Plugin\LoadCheck;

use PDO;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginInitializer;

/**
 * Loads the plugins as if some of them were switched on or off. The database stays as it is.
 */
final class CheckPluginInitializer extends PluginInitializer
{
    /**
     * @param array<string, string> $pluginDirectories
     * @param list<string>          $active
     * @param list<string>          $inactive
     * @param array<string, string> $files             directories used instead of the present ones, by plugin
     */
    public function __construct(PDO $connection, array $pluginDirectories, private readonly array $active, private readonly array $inactive, private readonly array $files)
    {
        parent::__construct($connection, $pluginDirectories);
    }

    protected function readActivePlugins(): array
    {
        $plugins = array_diff_key(parent::readActivePlugins(), array_flip($this->inactive));
        foreach ($this->active as $name) {
            $plugins[$name] ??= ['version' => '0.0.0', 'namespace' => 'ShopwarePlugins'];
        }

        return $plugins;
    }

    protected function findPlugins(): array
    {
        $plugins = array_filter(parent::findPlugins(), fn (array $plugin): bool => !isset($this->files[$plugin['name']]));
        foreach ($this->files as $name => $directory) {
            $plugins[] = ['name' => $name, 'directory' => $directory, 'namespace' => 'ShopwarePlugins'];
        }

        return array_values($plugins);
    }
}
