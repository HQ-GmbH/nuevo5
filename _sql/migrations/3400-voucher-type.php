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
 * Type of a voucher ({@see \Nuevo5\Components\Voucher\VoucherType}, docs/backend/vouchers.md). Vouchers that exist
 * already get none and work as before.
 */
class Migrations_Migration3400 extends AbstractMigration
{
    public function up($modus)
    {
        $columns = $this->connection->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_emarketing_vouchers'"
        )->fetchAll(PDO::FETCH_COLUMN);
        if (!\in_array('voucher_type', $columns, true)) {
            $this->addSql('ALTER TABLE `s_emarketing_vouchers` ADD COLUMN `voucher_type` varchar(20) DEFAULT NULL');
        }
    }
}
