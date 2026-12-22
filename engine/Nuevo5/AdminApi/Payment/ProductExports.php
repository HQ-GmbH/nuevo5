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

namespace Nuevo5\AdminApi\Payment;

use Doctrine\DBAL\Connection;

/**
 * Active product exports that calculate shipping costs with a payment method, by its technical name or id, e.g.
 * {$sArticle|@shippingcost:"prepayment":"de"}.
 */
final class ProductExports
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array<int, string> $methods technical name by id
     *
     * @return array<int, array<int, string>> name of the export by id of the payment method and of the export
     */
    public function using(array $methods): array
    {
        $found = [];
        foreach ($this->connection->fetchAllAssociative("SELECT id, name, CONCAT_WS(' ', header, body, footer) AS template FROM s_export WHERE active = 1 ORDER BY name, id") as $export) {
            foreach ($methods as $id => $name) {
                if (self::names((string) $export['template'], $name) || self::names((string) $export['template'], (string) $id)) {
                    $found[$id][(int) $export['id']] = (string) $export['name'];
                }
            }
        }

        return $found;
    }

    public static function names(string $template, string $method): bool
    {
        // In any case: the database compares the name
        return $method !== '' && preg_match('/shippingcost\s*:\s*(["\']?)' . preg_quote($method, '/') . '\1\s*[:|}]/i', $template) === 1;
    }
}
