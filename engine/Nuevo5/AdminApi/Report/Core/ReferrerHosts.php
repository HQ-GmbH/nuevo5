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

namespace Nuevo5\AdminApi\Report\Core;

use Doctrine\DBAL\Connection;

/**
 * Names of the websites visitors come from, taken from the addresses of the referring pages.
 */
class ReferrerHosts
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * SQL for the host of an address, with its port, in lower case.
     */
    public static function expression(string $column): string
    {
        return "LOWER(SUBSTRING_INDEX(SUBSTRING_INDEX(" . $column . ", '/', 3), '/', -1))";
    }

    /**
     * Name shown for a host: without port, account and "www."; null if there is none.
     */
    public static function name(string $host): ?string
    {
        $host = (string) preg_replace(['/^.*@/', '/[?#].*$/s', '/:\d*$/', '/^www\./'], '', $host);

        return $host === '' ? null : $host;
    }

    /**
     * Names of the own shops, whose pages are no referrers.
     *
     * @return array<string, true>
     */
    public function own(): array
    {
        $own = [];
        foreach ($this->connection->fetchAllAssociative('SELECT host, hosts FROM s_core_shops') as $shop) {
            foreach (explode("\n", $shop['host'] . "\n" . $shop['hosts']) as $host) {
                $name = self::name(strtolower(trim($host)));
                if ($name !== null) {
                    $own[$name] = true;
                }
            }
        }

        return $own;
    }
}
