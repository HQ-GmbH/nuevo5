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

/**
 * Which configuration file counts during an update. The page "Updates" asks before the shop is closed, the updater before
 * its first step; the updater has no kernel, so this class needs nothing else of the shop.
 */
final class ConfigFile
{
    /**
     * Name of a config_<environment>.php that is certainly read instead of config.php: by the kernel at the end of the
     * update ("production") or, with the environment of the server, by the shop. The migrations could run in another
     * database than that of the shop. Other files of this kind may be left over, so they do not count. Nothing is executed.
     *
     * @param string|null $environment null: the one of the server, as in shopware.php
     */
    public static function overriding(string $shopPath, ?string $environment = null): ?string
    {
        $environment ??= getenv('SHOPWARE_ENV') ?: getenv('REDIRECT_SHOPWARE_ENV') ?: 'production';
        foreach ([$environment, 'production'] as $name) {
            if (is_file($shopPath . '/config_' . $name . '.php')) {
                return 'config_' . $name . '.php';
            }
        }

        return null;
    }
}
