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
 * Batch processing of orders in the background processing (Nuevo5\AdminApi\Runs\BackgroundRuns, cron job
 * "Nuevo5BackgroundRuns", console "nuevo5:runs:work").
 *
 * - s_nuevo5_order_batch_runs: one row per run. "user_…" is who created it, "worker_…" whose privileges it uses (who
 *   continued it last).
 * - s_nuevo5_order_batch_items: one row per order with its result and how far the work on it got ("step"), so that
 *   nothing happens twice when an interrupted run is continued. No customer data and no mail texts.
 */
class Migrations_Migration3198 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_order_batch_runs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `token_id` int(11) DEFAULT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `worker_user_id` int(11) DEFAULT NULL,
  `worker_token_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  `operations` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `total` int(11) NOT NULL DEFAULT 0,
  `background` tinyint(1) NOT NULL DEFAULT 0,
  `background_error` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `background_status` (`background`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_order_batch_items` (
  `run_id` int(11) unsigned NOT NULL,
  `position` int(11) unsigned NOT NULL,
  `order_id` int(11) NOT NULL,
  `order_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `state` tinyint(1) NOT NULL DEFAULT 0,
  `step` tinyint(1) NOT NULL DEFAULT 0,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `status_before` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `document_before` int(11) DEFAULT NULL,
  `document_id` int(11) DEFAULT NULL,
  `document_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `document_skipped` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mail_template` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mail_state` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'none',
  `attachments` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_detail` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`run_id`, `position`),
  UNIQUE KEY `run_order` (`run_id`, `order_id`),
  KEY `run_state` (`run_id`, `state`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `s_nuevo5_order_batch_items_run` FOREIGN KEY (`run_id`) REFERENCES `s_nuevo5_order_batch_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
