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

namespace Shopware\Recovery\Common;

use PDO;
use RuntimeException;

/**
 * Minimum database version for installer and updater, read from the system requirements of nuevo5
 * (engine/Shopware/Components/Check/Data/System.xml).
 *
 * The parsing of the version is a copy of Shopware\Components\Check\MySQLVersionExtractor: the updater runs before
 * the files of the shop are replaced and must not depend on the old version of that class.
 */
class DatabaseRequirement
{
    public const SYSTEM_XML = '/engine/Shopware/Components/Check/Data/System.xml';

    public function __construct(
        private readonly string $minimumMySQL,
        private readonly string $minimumMariaDB
    ) {
    }

    public static function fromFile(string $file): self
    {
        $xml = is_readable($file) ? simplexml_load_string((string) file_get_contents($file)) : false;
        if ($xml !== false) {
            foreach ($xml->requirement as $requirement) {
                if ((string) $requirement->name === 'database' && (string) $requirement->mysql !== '' && (string) $requirement->mariadb !== '') {
                    return new self((string) $requirement->mysql, (string) $requirement->mariadb);
                }
            }
        }

        throw new RuntimeException(sprintf('Cannot read the database requirements from %s.', $file));
    }

    /**
     * @throws UnsupportedDatabaseVersionException
     */
    public function checkConnection(PDO $connection): void
    {
        $statement = $connection->query('SELECT VERSION()');
        $this->check($statement === false ? '' : (string) $statement->fetchColumn());
    }

    /**
     * @throws UnsupportedDatabaseVersionException
     */
    public function check(string $versionString): void
    {
        [$platform, $version] = self::parse($versionString);
        $minimum = $platform === 'MariaDB' ? $this->minimumMariaDB : $this->minimumMySQL;

        if ($version === '' || version_compare($version, $minimum, '<')) {
            throw new UnsupportedDatabaseVersionException(
                $platform . ' ' . ($version === '' ? $versionString : $version),
                $this->minimumMySQL,
                $this->minimumMariaDB
            );
        }
    }

    /**
     * @return array{0: string, 1: string} platform ("MySQL" or "MariaDB") and version, empty if it is not readable
     */
    public static function parse(string $versionString): array
    {
        // MariaDB 10 and later may put "5.5.5-" in front of the real version, MySQL never does.
        $version = preg_replace('/^5\.5\.5-(?=(?:mariadb-)?\d+\.\d+)/i', '', $versionString, 1, $prefixes);
        $platform = $prefixes > 0 || stripos($versionString, 'mariadb') !== false ? 'MariaDB' : 'MySQL';

        return [$platform, preg_match('/^(?:mariadb-)?(\d+\.\d+(?:\.\d+)?)/i', (string) $version, $match) ? $match[1] : ''];
    }
}
