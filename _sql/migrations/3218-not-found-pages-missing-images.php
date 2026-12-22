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
 * Lists of the system check (docs/backend/not-found-pages.md, docs/backend/missing-images.md):
 *
 * - s_nuevo5_not_found: addresses visitors did not find, summed up per shop and address. No IP address, no browser, no
 *   unknown parameters. Collation as in s_core_rewrite_urls, because both are compared.
 * - s_nuevo5_missing_media: pictures of articles whose file the last search did not find.
 * - Settings "nuevo5NotFoundLog" (off until the operator switches it on) and "nuevo5NotFoundRetentionDays".
 * - Cron job "Nuevo5NotFoundCleanup", every night.
 */
class Migrations_Migration3218 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_not_found` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `shop_id` INT UNSIGNED NOT NULL,
    `address_hash` CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `path` VARCHAR(255) NOT NULL,
    `parameters` VARCHAR(255) NOT NULL DEFAULT '',
    `referer` VARCHAR(255) NULL DEFAULT NULL,
    `hits` INT UNSIGNED NOT NULL DEFAULT 1,
    `first_seen_at` DATETIME NOT NULL,
    `last_seen_at` DATETIME NOT NULL,
    `redirect_to` VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `address` (`shop_id`, `address_hash`),
    KEY `first_seen_at` (`first_seen_at`),
    KEY `last_seen_at` (`last_seen_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_missing_media` (
    `media_id` INT UNSIGNED NOT NULL,
    `checked_at` DATETIME NOT NULL,
    PRIMARY KEY (`media_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci
SQL);
        foreach ([
            ['nuevo5NotFoundLog', false, 'Collect pages that were not found', 'Sums up addresses of the shop that do not exist, without personal data.', 'boolean'],
            ['nuevo5NotFoundRetentionDays', 30, 'Keep pages that were not found (days)', 'Entries are deleted so many days after the last visit.', 'number'],
        ] as [$name, $value, $label, $description, $type]) {
            $this->addSql(sprintf(
                <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT 0, %1$s, %2$s, %3$s, %4$s, %5$s, 0, 0, 0, NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
SQL,
                $this->connection->quote($name),
                $this->connection->quote(serialize($value)),
                $this->connection->quote($label),
                $this->connection->quote($description),
                $this->connection->quote($type)
            ));
        }
        $this->addSql(<<<'SQL'
INSERT INTO `s_crontab` (`name`, `action`, `elementID`, `data`, `next`, `start`, `interval`, `active`, `disable_on_error`, `end`, `inform_template`, `inform_mail`, `pluginID`)
SELECT 'Clean up pages not found', 'Nuevo5NotFoundCleanup', NULL, '', DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 1 DAY), INTERVAL '4:10' HOUR_MINUTE), NULL, 86400, 1, 0, NOW(), '', '', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_crontab` WHERE `action` = 'Nuevo5NotFoundCleanup')
SQL);
    }
}
