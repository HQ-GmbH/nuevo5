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
 * DATEV export, proof of the handover (docs/handbuch/datev-export.md, "Nachweis der Übergabe"): what a run stores for
 * each document, so that the list of a final export never depends on the current state of the shop.
 *
 * - type_key, type_name, order_number, currency, reference_number (invoice a correction belongs to)
 * - booked_cents: debit minus credit of the bookings in euro cents
 * - created_pdf_sha256, created_xml_sha256: checksums from the creation of the document (s_nuevo5_documents)
 * - printed_date: date on the document, which can differ from the day it was created (s_nuevo5_documents)
 * - previous_exports: earlier final exports with the same document
 * - files: name, package, size and SHA-256 of the files handed over (JSON)
 *
 * Runs created before stay as they are: their new columns are empty.
 */
class Migrations_Migration3395 extends AbstractMigration
{
    private const COLUMNS = [
        'type_key' => 'varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
        'type_name' => 'varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
        'order_number' => 'varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
        'currency' => 'varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
        'reference_number' => 'varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
        'booked_cents' => 'bigint(20) DEFAULT NULL',
        'created_pdf_sha256' => 'varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
        'created_xml_sha256' => 'varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL',
        'printed_date' => 'date DEFAULT NULL',
        'previous_exports' => 'text COLLATE utf8mb4_unicode_ci DEFAULT NULL',
        'files' => 'text COLLATE utf8mb4_unicode_ci DEFAULT NULL',
    ];

    public function up($modus)
    {
        $existing = $this->connection->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_datev_run_items'"
        )->fetchAll(PDO::FETCH_COLUMN);
        $changes = [];
        foreach (self::COLUMNS as $name => $definition) {
            if (!\in_array($name, $existing, true)) {
                $changes[] = 'ADD COLUMN `' . $name . '` ' . $definition;
            }
        }
        $index = $this->connection->query(
            "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_datev_run_items' AND INDEX_NAME = 'document_id'"
        )->fetchColumn();
        if ((int) $index === 0) {
            $changes[] = 'ADD KEY `document_id` (`document_id`)';
        }
        if ($changes !== []) {
            $this->addSql('ALTER TABLE `s_nuevo5_datev_run_items` ' . implode(', ', $changes));
        }
    }
}
