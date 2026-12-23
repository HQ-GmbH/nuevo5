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

use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\SdkVersion;

/**
 * Checksum of the active plugins and their versions. An open backend compares it to notice that plugins changed.
 */
final class ExtensionState
{
    public static function read(Connection $connection): string
    {
        // After an upload the new files are delivered already, before the update of the plugin runs
        $plugins = $connection->fetchAllNumeric(
            'SELECT name, version, update_version FROM s_core_plugins WHERE active = 1 AND installation_date IS NOT NULL ORDER BY id'
        );

        return hash('xxh32', serialize([SdkVersion::current(), array_map(static fn (array $row): array => array_map('\strval', $row), $plugins)]));
    }
}
