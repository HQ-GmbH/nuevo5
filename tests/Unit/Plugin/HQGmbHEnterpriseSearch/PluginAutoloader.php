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

namespace Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch;

/**
 * Loads classes of the bundled plugin HQGmbHEnterpriseSearch (custom/project) in unit tests. The unit tests only load
 * the Composer autoloader; in the shop the plugin loader registers the namespace.
 */
final class PluginAutoloader
{
    public const PLUGIN_DIR = __DIR__ . '/../../../../custom/project/HQGmbHEnterpriseSearch';

    private const PREFIX = 'HQGmbHEnterpriseSearch\\';

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        spl_autoload_register(static function (string $class): void {
            if (!str_starts_with($class, self::PREFIX)) {
                return;
            }
            $file = self::PLUGIN_DIR . '/' . str_replace('\\', '/', substr($class, \strlen(self::PREFIX))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}
