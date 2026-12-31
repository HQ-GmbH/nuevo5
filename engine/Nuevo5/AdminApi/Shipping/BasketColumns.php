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

namespace Nuevo5\AdminApi\Shipping;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Sql\SqlTrial;

/**
 * Checks the setting "premiumshippiungasketselect": SQL that adds columns to the query of the basket. The checkout runs
 * it for every order, together with the conditions of all shipping methods, so a mistake in it stops them all.
 *
 * @phpstan-import-type Problem from SqlTrial
 */
final class BasketColumns
{
    public const SETTING = 'premiumshippiungasketselect';

    public function __construct(private readonly Connection $connection, private readonly SqlProbe $probe)
    {
    }

    /**
     * @return Problem|null null if the shop can use the columns
     */
    public function problem(string $sql): ?array
    {
        // The shop never runs the condition of the fallback method
        $rows = $this->connection->fetchAllAssociative(
            "SELECT id, name, bind_sql FROM s_premium_dispatch WHERE active = 1 AND type != ? AND bind_sql IS NOT NULL AND bind_sql != ''",
            [ShippingMethodInput::TYPE_FALLBACK]
        );
        $conditions = array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'sql' => (string) $row['bind_sql']], $rows);

        return $this->probe->additionalColumns($sql, $conditions);
    }
}
