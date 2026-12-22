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
 * Clean-up of unused media, emptying the trash and creating thumbnails in the background processing
 * (Nuevo5\AdminApi\Runs\BackgroundRuns).
 *
 * - s_nuevo5_media_runs: one row per run. "position" and "total" show the progress of the current phase, "cursor_…" is
 *   where the search or the creation of thumbnails goes on.
 * - s_nuevo5_media_run_items: one row per medium in question with what the search found and what happened to it.
 *   "album_id" is the album before the clean-up, so that the clean-up can be undone. "stem" is the file name without
 *   extension in lower case, empty if it cannot be found reliably in texts.
 */
class Migrations_Migration3201 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_media_runs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `token_id` int(11) DEFAULT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  `album_id` int(11) DEFAULT NULL,
  `position` int(11) unsigned NOT NULL DEFAULT 0,
  `total` int(11) unsigned NOT NULL DEFAULT 0,
  `cursor_table` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cursor_id` bigint(20) DEFAULT NULL,
  `background` tinyint(1) NOT NULL DEFAULT 0,
  `background_error` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `background_status` (`background`, `status`),
  KEY `type_status` (`type`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_media_run_items` (
  `run_id` int(11) unsigned NOT NULL,
  `media_id` int(11) NOT NULL,
  `album_id` int(11) DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `stem` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  `file_size` bigint(20) unsigned NOT NULL DEFAULT 0,
  `state` varchar(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `selected` tinyint(1) NOT NULL DEFAULT 0,
  `result` varchar(20) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`run_id`, `media_id`),
  KEY `run_stem` (`run_id`, `stem`),
  KEY `run_state` (`run_id`, `state`),
  KEY `run_result` (`run_id`, `selected`, `result`),
  CONSTRAINT `s_nuevo5_media_run_items_run` FOREIGN KEY (`run_id`) REFERENCES `s_nuevo5_media_runs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
