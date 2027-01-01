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
 * - s_nuevo5_document_contents: countries and VAT ID of the document as they were when it was created
 *   (Nuevo5\Components\Document\DocumentParties), so that a later change of the addresses or of the tax rules does not
 *   change its bookings. NULL for existing documents: nothing is made up for them, they use the addresses of the order.
 * - s_nuevo5_datev_log: text of an entry as code and values, so that it can be shown in other languages. NULL for existing
 *   entries, which keep their text.
 *
 * Repeating the migration changes nothing.
 */
class Migrations_Migration3398 extends AbstractMigration
{
    public function up($modus)
    {
        $columns = $this->connection->query(
            "SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('s_nuevo5_document_contents', 's_nuevo5_datev_log')"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach (['billing_country' => 10, 'shipping_country' => 10, 'tax_country' => 10, 'vat_id' => 50] as $column => $length) {
            if (!\in_array('s_nuevo5_document_contents.' . $column, $columns, true)) {
                $this->addSql(sprintf('ALTER TABLE `s_nuevo5_document_contents` ADD COLUMN `%s` varchar(%d) COLLATE utf8mb4_unicode_ci DEFAULT NULL', $column, $length));
            }
        }
        if (!\in_array('s_nuevo5_datev_log.message', $columns, true)) {
            $this->addSql('ALTER TABLE `s_nuevo5_datev_log` ADD COLUMN `message` text COLLATE utf8mb4_unicode_ci DEFAULT NULL');
        }
    }
}
