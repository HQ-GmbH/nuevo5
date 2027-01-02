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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Type of the voucher of an order position ({@see \Nuevo5\Components\Voucher\VoucherType}), stored when the order is
 * created, and the same for the positions of accounting documents. Existing orders and documents get none (NULL): nobody
 * knows what the entry was then, they are booked and shown as before.
 *
 * Repeating the migration changes nothing.
 */
class Migrations_Migration3401 extends AbstractMigration
{
    public function up($modus)
    {
        $tables = $this->connection->query(
            "SELECT TABLE_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('s_order_details', 's_nuevo5_document_positions') AND COLUMN_NAME = 'voucher_type'"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach (['s_order_details', 's_nuevo5_document_positions'] as $table) {
            if (!\in_array($table, $tables, true)) {
                $this->addSql(sprintf('ALTER TABLE `%s` ADD COLUMN `voucher_type` varchar(20) DEFAULT NULL', $table));
            }
        }
    }
}
