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
 * DATEV export in the core (docs/ROADMAP.md, "DATEV-Export"; docs/handbuch/datev-export.md). Values are literals: the
 * updater runs migrations without the autoloader of the shop.
 *
 * - s_nuevo5_datev_settings: the settings (one row, JSON).
 * - s_nuevo5_datev_runs and …_run_items: background runs (preview, trial export, final export) with the documents
 *   they process in steps, their bookings and messages; number, date and amount of each document when the run was
 *   created, so a final export fails if a document changes during the run.
 * - s_nuevo5_datev_exports: protocol of final exports (period, user, number of documents and bookings, SHA-256 of the
 *   file, lifting of the lock).
 * - s_nuevo5_datev_documents: documents exported finally (each exactly once); they are locked against changes.
 * - s_nuevo5_datev_log: protocol of finalising, lifting the lock and changes of the settings.
 * - ACL resource "datev" with the privileges read, settings, preview, export, finalize, unlock.
 * - Daily cron job "Nuevo5DatevCleanup" that deletes old runs and their files.
 */
class Migrations_Migration3190 extends AbstractMigration
{
    public const PRIVILEGES = ['read', 'settings', 'preview', 'export', 'finalize', 'unlock'];

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_settings` (
  `id` tinyint(1) unsigned NOT NULL,
  `data` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_at` datetime NOT NULL,
  `changed_by` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_runs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `period_from` date NOT NULL,
  `period_to` date NOT NULL,
  `options` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `settings` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  `total` int(11) NOT NULL DEFAULT 0,
  `processed` int(11) NOT NULL DEFAULT 0,
  `summary` longtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `files` longtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `message` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `export_id` int(11) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_run_items` (
  `run_id` int(11) unsigned NOT NULL,
  `position` int(11) unsigned NOT NULL,
  `document_id` int(11) NOT NULL,
  `doc_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `doc_date` datetime DEFAULT NULL,
  `doc_amount` double DEFAULT NULL,
  `state` tinyint(1) NOT NULL DEFAULT 0,
  `bookings` longtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `messages` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`run_id`, `position`),
  KEY `run_state` (`run_id`, `state`),
  CONSTRAINT `s_nuevo5_datev_run_items_run` FOREIGN KEY (`run_id`) REFERENCES `s_nuevo5_datev_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_exports` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `run_id` int(11) unsigned DEFAULT NULL,
  `period_from` date NOT NULL,
  `period_to` date NOT NULL,
  `created_at` datetime NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `documents` int(11) NOT NULL DEFAULT 0,
  `bookings` int(11) NOT NULL DEFAULT 0,
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `unlocked_at` datetime DEFAULT NULL,
  `unlocked_by` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `unlock_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `period` (`period_from`, `period_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_documents` (
  `document_id` int(11) NOT NULL,
  `export_id` int(11) unsigned NOT NULL,
  `exported_at` datetime NOT NULL,
  PRIMARY KEY (`document_id`),
  KEY `export_id` (`export_id`),
  CONSTRAINT `s_nuevo5_datev_documents_export` FOREIGN KEY (`export_id`) REFERENCES `s_nuevo5_datev_exports` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_log` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `action` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `export_id` int(11) unsigned DEFAULT NULL,
  `details` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql("INSERT INTO `s_core_acl_resources` (`name`) SELECT 'datev' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_acl_resources` WHERE `name` = 'datev')");
        $this->addSql("SET @datevResourceId = (SELECT `id` FROM `s_core_acl_resources` WHERE `name` = 'datev' LIMIT 1)");
        foreach (self::PRIVILEGES as $privilege) {
            $this->addSql(sprintf(
                'INSERT INTO `s_core_acl_privileges` (`resourceID`, `name`) SELECT @datevResourceId, %1$s FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_acl_privileges` WHERE `resourceID` = @datevResourceId AND `name` = %1$s)',
                $this->connection->quote($privilege)
            ));
        }

        $this->addSql(<<<'SQL'
INSERT INTO `s_crontab` (`name`, `action`, `elementID`, `data`, `next`, `start`, `interval`, `active`, `disable_on_error`, `end`, `inform_template`, `inform_mail`, `pluginID`)
SELECT 'DATEV export: delete old runs', 'Nuevo5DatevCleanup', NULL, '', NOW(), NULL, 86400, 1, 0, NOW(), '', '', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_crontab` WHERE `action` = 'Nuevo5DatevCleanup')
SQL);
    }
}
