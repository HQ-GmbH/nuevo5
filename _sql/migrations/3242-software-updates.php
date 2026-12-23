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
 * Signed updates from the backend (docs/backend/software-updates.md):
 *
 * - s_nuevo5_update_settings: one row with the switch (off by default) and the result of the last search.
 * - s_nuevo5_update_history: updates started from the backend.
 * - Cron job "Nuevo5UpdateSearch": daily search, does nothing until it is switched on in the backend. Every shop gets
 *   its own time in the night, so that they do not all ask at once.
 */
class Migrations_Migration3242 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_update_settings` (
  `id` tinyint(3) unsigned NOT NULL,
  `enabled` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `daily_search` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `enabled_by` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `enabled_at` datetime DEFAULT NULL,
  `searched_at` datetime DEFAULT NULL,
  `search_result` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manifest` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `highest_version` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `highest_created` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_update_history` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `from_version` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_version` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `started_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        // Between 1 and 6 o'clock of the next night
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_crontab` (`name`, `action`, `elementID`, `data`, `next`, `start`, `interval`, `active`, `disable_on_error`, `end`, `inform_template`, `inform_mail`, `pluginID`)
SELECT 'Search for updates', 'Nuevo5UpdateSearch', NULL, '', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 1 DAY), INTERVAL %d SECOND), NULL, 86400, 1, 0, NOW(), '', '', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_crontab` WHERE `action` = 'Nuevo5UpdateSearch')
SQL,
            random_int(3600, 21600)
        ));
    }
}
