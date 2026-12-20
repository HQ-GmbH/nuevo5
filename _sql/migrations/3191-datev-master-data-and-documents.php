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
 * DATEV export: customer master data and document images in the DATEV formats (decision of 20.12.2026; see
 * docs/handbuch/datev-export.md). Values are literals: the updater runs migrations without the autoloader of the shop.
 *
 * - s_nuevo5_datev_document_guids: one GUID per document for the document package (document.xml) and the document
 *   link of the booking batch ("Beleglink", field 20); stays the same if a document is exported again.
 * - s_nuevo5_datev_run_files: PDFs of a run with their package (ZIP file) and GUID.
 * - s_nuevo5_datev_run_debtors: customer accounts of a run (one row per account) for "Debitoren/Kreditoren".
 * - s_nuevo5_datev_debtors: customer accounts as last exported finally (hash of the row), so a later export only
 *   contains new or changed accounts.
 */
class Migrations_Migration3191 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_document_guids` (
  `document_id` int(11) NOT NULL,
  `guid` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`document_id`),
  UNIQUE KEY `guid` (`guid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_run_files` (
  `run_id` int(11) unsigned NOT NULL,
  `document_id` int(11) NOT NULL,
  `package` smallint(5) unsigned NOT NULL,
  `file_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guid` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`run_id`, `document_id`),
  KEY `run_package` (`run_id`, `package`, `document_id`),
  CONSTRAINT `s_nuevo5_datev_run_files_run` FOREIGN KEY (`run_id`) REFERENCES `s_nuevo5_datev_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_run_debtors` (
  `run_id` int(11) unsigned NOT NULL,
  `account` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `data` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `hash` char(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`run_id`, `account`),
  CONSTRAINT `s_nuevo5_datev_run_debtors_run` FOREIGN KEY (`run_id`) REFERENCES `s_nuevo5_datev_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_debtors` (
  `account` varchar(9) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hash` char(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `export_id` int(11) unsigned DEFAULT NULL,
  `exported_at` datetime NOT NULL,
  PRIMARY KEY (`account`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
