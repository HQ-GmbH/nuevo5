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
 * Adds the billing and the shipping address of an accounting document to s_nuevo5_document_contents, as JSON
 * (Nuevo5\Components\Document\DocumentAddress). Cancellations and credit notes have those of their invoice, even if the
 * address of the order was changed since. NULL for existing documents, for them the address of the order applies as
 * before.
 *
 * Repeating the migration changes nothing.
 */
class Migrations_Migration3399 extends AbstractMigration
{
    public function up($modus)
    {
        $columns = $this->connection->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_document_contents'"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach (['billing_address', 'shipping_address'] as $column) {
            if (!\in_array($column, $columns, true)) {
                $this->addSql(sprintf('ALTER TABLE `s_nuevo5_document_contents` ADD COLUMN `%s` text COLLATE utf8mb4_unicode_ci DEFAULT NULL', $column));
            }
        }
    }
}
