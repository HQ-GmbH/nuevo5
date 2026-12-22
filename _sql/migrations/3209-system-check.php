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
 * System check in the new backend (docs/backend/system-check.md):
 *
 * - s_nuevo5_system_check_results: last result of each check, without names of records.
 * - s_nuevo5_system_check_acknowledgements: findings someone marked as intended, with a reason.
 * - s_nuevo5_cron_alert, s_nuevo5_cron_alert_problems: settings and state of the e-mail warning, off by default.
 * - Privileges of the resource "systeminfo": "security" (details of the security checks), "update" (mark findings as
 *   intended) and "heartbeat" (monitoring from outside, without "read"). No role gets them automatically.
 */
class Migrations_Migration3209 extends AbstractMigration
{
    /**
     * privilege => privilege it needs
     */
    public const PRIVILEGES = ['security' => 'read', 'update' => 'read', 'heartbeat' => null];

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_system_check_results` (
  `check_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `finding_count` int(11) unsigned NOT NULL DEFAULT 0,
  `details` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `checked_at` datetime NOT NULL,
  PRIMARY KEY (`check_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_system_check_acknowledgements` (
  `check_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int(11) unsigned NOT NULL DEFAULT 0,
  `reason` varchar(50) COLLATE utf8mb4_bin NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `record` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `label` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `comment` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  PRIMARY KEY (`check_key`, `entity_id`, `reason`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_cron_alert` (
  `id` tinyint(3) unsigned NOT NULL,
  `active` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `recipients` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `threshold_minutes` smallint(5) unsigned NOT NULL DEFAULT 60,
  `host` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_mail_at` datetime DEFAULT NULL,
  `next_attempt_at` datetime DEFAULT NULL,
  `last_error_at` datetime DEFAULT NULL,
  `failed_attempts` smallint(5) unsigned NOT NULL DEFAULT 0,
  `seen_cron_at` datetime DEFAULT NULL,
  `seen_console_at` datetime DEFAULT NULL,
  `changed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql('INSERT IGNORE INTO `s_nuevo5_cron_alert` (`id`) VALUES (1)');
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_cron_alert_problems` (
  `problem_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `first_seen_at` datetime NOT NULL,
  `last_seen_at` datetime NOT NULL,
  `notified_at` datetime DEFAULT NULL,
  `reminders` tinyint(3) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`problem_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql("SET @systemInfoId = (SELECT `id` FROM `s_core_acl_resources` WHERE `name` = 'systeminfo' LIMIT 1)");
        foreach (self::PRIVILEGES as $privilege => $needs) {
            $name = $this->connection->quote($privilege);
            $this->addSql(sprintf(
                'INSERT INTO `s_core_acl_privileges` (`resourceID`, `name`) SELECT @systemInfoId, %1$s FROM DUAL WHERE @systemInfoId IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `s_core_acl_privileges` WHERE `resourceID` = @systemInfoId AND `name` = %1$s)',
                $name
            ));
            if ($needs !== null) {
                $this->addSql(sprintf(
                    'INSERT IGNORE INTO `s_core_acl_privilege_requirements` (`privilege_id`, `required_privilege_id`) SELECT p.`id`, r.`id` FROM `s_core_acl_privileges` p JOIN `s_core_acl_privileges` r ON r.`resourceID` = p.`resourceID` AND r.`name` = %s WHERE p.`resourceID` = @systemInfoId AND p.`name` = %s',
                    $this->connection->quote($needs),
                    $name
                ));
            }
        }
    }
}
