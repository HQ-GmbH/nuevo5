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
 * Imports of shopping worlds (docs/backend/emotion-transfer.md): what an uploaded file contains and how far its import
 * is. "directory" is only the random name of the directory with the files. "background" and "background_error" as in
 * migration 3181. "attempts" counts how often the current step was begun. The cron job "Nuevo5EmotionImportCleanup"
 * deletes files nobody imported after a day and finished imports after 30 days.
 */
class Migrations_Migration3232 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_emotion_import_runs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned DEFAULT NULL,
  `token_id` int(11) unsigned DEFAULT NULL,
  `directory` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `package` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `preset_id` int(11) unsigned DEFAULT NULL,
  `total` int(11) unsigned NOT NULL DEFAULT 0,
  `done` int(11) unsigned NOT NULL DEFAULT 0,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `emotion_id` int(11) unsigned DEFAULT NULL,
  `warnings` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `background` tinyint(1) NOT NULL DEFAULT 0,
  `background_error` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `background` (`background`, `status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_crontab` (`name`, `action`, `elementID`, `data`, `next`, `start`, `interval`, `active`, `disable_on_error`, `end`, `inform_template`, `inform_mail`, `pluginID`)
SELECT 'Clean-up of shopping world imports', 'Nuevo5EmotionImportCleanup', NULL, '', NOW(), NULL, 3600, 1, 0, NOW(), '', '', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_crontab` WHERE `action` = 'Nuevo5EmotionImportCleanup')
SQL);
    }
}
