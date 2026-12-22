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
 * Changes of large branches of the category tree in the background (docs/backend/categories.md): paths, articles
 * shown and SEO URLs after moving, renaming or rebuilding, and articles a first subcategory takes over ("source_id").
 * "last_id" is the last category or article done. "background" and "background_error" as in migration 3181.
 * Finished runs are deleted after 30 days. No personal data.
 */
class Migrations_Migration3202 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_category_runs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_id` int(11) unsigned NOT NULL,
  `source_id` int(11) unsigned DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `background` tinyint(1) NOT NULL DEFAULT 0,
  `background_error` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total` int(11) unsigned NOT NULL DEFAULT 0,
  `done` int(11) unsigned NOT NULL DEFAULT 0,
  `last_id` int(11) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `background` (`background`, `status`, `id`),
  KEY `category_id` (`category_id`, `status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
