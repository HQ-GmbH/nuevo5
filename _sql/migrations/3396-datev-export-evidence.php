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
 * DATEV export, proof of the handover (docs/handbuch/datev-export.md, "Nachweis der Übergabe").
 *
 * - s_nuevo5_datev_exports: evidence (JSON, written once with the final export) and its SHA-256. Exports made before
 *   have none; nothing is made up for them.
 * - s_nuevo5_datev_log: index for the entries of an export.
 * - s_nuevo5_datev_export_confirmations: what the accounting software reported after the import. Entries are only
 *   added; a correction is a new entry.
 */
class Migrations_Migration3396 extends AbstractMigration
{
    public function up($modus)
    {
        $columns = $this->connection->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_datev_exports'"
        )->fetchAll(PDO::FETCH_COLUMN);
        if (!\in_array('evidence', $columns, true)) {
            $this->addSql("ALTER TABLE `s_nuevo5_datev_exports`
                ADD COLUMN `evidence` longtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                ADD COLUMN `evidence_sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''");
        }
        $index = $this->connection->query(
            "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_datev_log' AND INDEX_NAME = 'export_id'"
        )->fetchColumn();
        if ((int) $index === 0) {
            $this->addSql('ALTER TABLE `s_nuevo5_datev_log` ADD KEY `export_id` (`export_id`)');
        }

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_export_confirmations` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `export_id` int(11) unsigned NOT NULL,
  `confirmed_on` date NOT NULL,
  `confirmed_by` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `count_kind` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `count_value` int(11) DEFAULT NULL,
  `sum_kind` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sum_cents` bigint(20) DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `export_id` (`export_id`),
  CONSTRAINT `s_nuevo5_datev_export_confirmations_export` FOREIGN KEY (`export_id`) REFERENCES `s_nuevo5_datev_exports` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
