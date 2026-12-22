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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Indexes for the global search and the start page of the new backend (docs/backend/dashboard.md): customers and orders by
 * the start of number, last name and company, and the reviews that wait for approval. Without them every search would read
 * the whole tables.
 */
class Migrations_Migration3216 extends AbstractMigration
{
    /**
     * Table, name of the index, columns. 40 characters are enough to tell names apart and keep the index small.
     */
    private const INDEXES = [
        ['s_user', 'nuevo5_customernumber', '`customernumber`'],
        ['s_user', 'nuevo5_lastname', '`lastname`(40), `firstname`(40)'],
        ['s_user_addresses', 'nuevo5_company', '`company`(40)'],
        ['s_order_billingaddress', 'nuevo5_lastname', '`lastname`(40), `firstname`(40)'],
        ['s_order_billingaddress', 'nuevo5_company', '`company`(40)'],
        ['s_articles_vote', 'nuevo5_active', '`active`, `datum`'],
    ];

    public function up($modus)
    {
        foreach (self::INDEXES as [$table, $name, $columns]) {
            $exists = $this->connection->query(sprintf('SHOW INDEX FROM `%s` WHERE Key_name = %s', $table, $this->connection->quote($name)));
            if ($exists === false || $exists->fetch() === false) {
                $this->addSql(sprintf('ALTER TABLE `%s` ADD INDEX `%s` (%s)', $table, $name, $columns));
            }
        }
    }
}
