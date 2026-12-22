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
declare(strict_types=1);

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Maintenance runs in the background (docs/backend/maintenance-runs.md): SEO URLs, top sellers, recommendations, repair
 * of the categories, warm-up of pages and themes, sitemap. "stages" is the plan the first step makes, "stage_index",
 * "stage_position" and "stage_done" say where the run is; "done" counts the finished stages. "background" and
 * "background_error" as in migration 3181. Finished runs are deleted after 30 days. No personal data.
 */
class Migrations_Migration3207 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_maintenance_runs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `shop_id` int(11) unsigned DEFAULT NULL,
  `options` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `stages` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `stage_index` int(11) unsigned NOT NULL DEFAULT 0,
  `stage_position` int(11) unsigned NOT NULL DEFAULT 0,
  `stage_done` int(11) unsigned NOT NULL DEFAULT 0,
  `total` int(11) unsigned NOT NULL DEFAULT 0,
  `done` int(11) unsigned NOT NULL DEFAULT 0,
  `failed` int(11) unsigned NOT NULL DEFAULT 0,
  `removed` int(11) unsigned NOT NULL DEFAULT 0,
  `failed_shops` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `background` tinyint(1) NOT NULL DEFAULT 0,
  `background_error` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `background` (`background`, `status`, `id`),
  KEY `kind` (`kind`, `status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
