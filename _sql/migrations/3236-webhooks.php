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
 * Webhooks (docs/backend/webhooks.md):
 *
 * - s_nuevo5_webhook: receivers with their secret and state.
 * - s_nuevo5_webhook_event, s_nuevo5_webhook_delivery: what happened and to whom it is or was sent.
 * - s_nuevo5_webhook_received: messages of incoming webhooks against replay, and wrong signatures per address.
 * - Resource "webhooks" with its privileges. No role gets them automatically.
 * - Setting "nuevo5Webhooks", off by default. It belongs to no form: the page of the webhooks switches it.
 *
 * Without foreign keys: they would lock rows of the receivers whenever something is saved. Repeating the migration
 * changes nothing.
 */
class Migrations_Migration3236 extends AbstractMigration
{
    /**
     * privilege => privilege it needs
     */
    public const PRIVILEGES = ['read' => null, 'create' => 'read', 'update' => 'read', 'delete' => 'read'];

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_webhook` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `url` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `events` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `previous_secret` varchar(100) COLLATE utf8mb4_bin DEFAULT NULL,
  `previous_until` datetime DEFAULT NULL,
  `ignore_token_id` int(11) DEFAULT NULL,
  `active` tinyint(1) unsigned NOT NULL DEFAULT 1,
  `disabled_reason` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `failures` int(11) unsigned NOT NULL DEFAULT 0,
  `failing_since` datetime DEFAULT NULL,
  `paused_until` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `changed_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `active` (`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_webhook_event` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_webhook_delivery` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `webhook_id` int(11) unsigned NOT NULL,
  `event_id` bigint(20) unsigned NOT NULL,
  `message_id` varchar(50) COLLATE utf8mb4_bin DEFAULT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `next_attempt_at` datetime NOT NULL,
  `response_status` smallint(5) unsigned DEFAULT NULL,
  `duration_ms` int(11) unsigned DEFAULT NULL,
  `error` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `due` (`webhook_id`, `status`, `next_attempt_at`),
  KEY `message_id` (`message_id`),
  KEY `event_id` (`event_id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_webhook_received` (
  `source` varchar(100) COLLATE utf8mb4_bin NOT NULL,
  `message_hash` char(64) COLLATE utf8mb4_bin NOT NULL,
  `state` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `hits` int(11) unsigned NOT NULL DEFAULT 1,
  `received_at` datetime NOT NULL,
  PRIMARY KEY (`source`, `message_hash`),
  KEY `received_at` (`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql("INSERT INTO `s_core_acl_resources` (`name`) SELECT 'webhooks' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_acl_resources` WHERE `name` = 'webhooks')");
        $this->addSql("SET @webhooksId = (SELECT `id` FROM `s_core_acl_resources` WHERE `name` = 'webhooks' LIMIT 1)");
        foreach (self::PRIVILEGES as $privilege => $needs) {
            $name = $this->connection->quote($privilege);
            $this->addSql(sprintf(
                'INSERT INTO `s_core_acl_privileges` (`resourceID`, `name`) SELECT @webhooksId, %1$s FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_acl_privileges` WHERE `resourceID` = @webhooksId AND `name` = %1$s)',
                $name
            ));
            if ($needs !== null) {
                $this->addSql(sprintf(
                    'INSERT IGNORE INTO `s_core_acl_privilege_requirements` (`privilege_id`, `required_privilege_id`) SELECT p.`id`, r.`id` FROM `s_core_acl_privileges` p JOIN `s_core_acl_privileges` r ON r.`resourceID` = p.`resourceID` AND r.`name` = %s WHERE p.`resourceID` = @webhooksId AND p.`name` = %s',
                    $this->connection->quote($needs),
                    $name
                ));
            }
        }

        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT 0, 'nuevo5Webhooks', 'b:0;', 'Webhooks senden', 'Meldet gespeicherte Änderungen an andere Systeme. Wird auf der Seite „Webhooks“ geschaltet.', 'boolean', 0, 0, 0, NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_config_elements` WHERE `name` = 'nuevo5Webhooks')
SQL);
    }
}
