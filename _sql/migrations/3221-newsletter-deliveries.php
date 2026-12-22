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
 * Newsletters in the new backend (docs/backend/newsletters.md):
 *
 * - s_nuevo5_newsletter_deliveries: which address got which newsletter, so that nobody gets one twice. Only a hash of
 *   the address. For newsletters that are being sent, the addresses that have them already are taken over; the numbers
 *   of finished ones are not known.
 * - s_nuevo5_newsletter_runs: sending in the background. "background" and "background_error" as in migration 3181.
 * - Basic setting "nuevo5NewsletterTracking" in the form "Newsletter": off for new installations; an update keeps the
 *   counting the shop had until now.
 *
 * The values are literals: the updater runs migrations without the autoloader of the shop. They are compared with the
 * constants of Nuevo5\Components\Newsletter by a test.
 */
class Migrations_Migration3221 extends AbstractMigration
{
    public const SETTING = 'nuevo5NewsletterTracking';

    /**
     * [label (de), description (de), label (en), description (en)]
     */
    public const TEXTS = [
        'Öffnungen und Klicks zählen',
        'Zählt, wie oft Newsletter geöffnet und Links darin angeklickt werden, und ordnet Bestellungen dem Newsletter zu. Ob du dafür eine Einwilligung brauchst, musst du selbst rechtlich prüfen. Aus: Newsletter enthalten kein Zählbild und keine Kennung in den Links.',
        'Count opened newsletters and clicks',
        'Counts how often newsletters are opened and links in them are clicked, and assigns orders to the newsletter. Whether you need consent for this is for you to check legally. Off: newsletters have neither a counting picture nor a mark in the links.',
    ];

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_newsletter_deliveries` (
  `newsletter_id` int(11) NOT NULL,
  `email_hash` binary(32) NOT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `claimed_at` datetime NOT NULL,
  PRIMARY KEY (`newsletter_id`, `email_hash`),
  KEY `status` (`newsletter_id`, `status`),
  KEY `claimed_at` (`claimed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_newsletter_runs` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `newsletter_id` int(11) NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `background` tinyint(1) NOT NULL DEFAULT 0,
  `background_error` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total` int(11) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `background` (`background`, `status`, `id`),
  KEY `newsletter_id` (`newsletter_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
INSERT IGNORE INTO `s_nuevo5_newsletter_deliveries` (`newsletter_id`, `email_hash`, `status`, `claimed_at`)
SELECT a.`lastmailing`, UNHEX(SHA2(LOWER(a.`email`), 256)), 'sent', NOW()
FROM `s_campaigns_mailaddresses` a INNER JOIN `s_campaigns_mailings` m ON m.`id` = a.`lastmailing`
WHERE m.`status` IN (0, 1)
SQL);

        $setting = $this->connection->quote(self::SETTING);
        $this->addSql("SET @formId = (SELECT `id` FROM `s_core_config_forms` WHERE `name` = 'Newsletter' LIMIT 1)");
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT @formId, %1$s, %2$s, %3$s, %4$s, 'boolean', 0, 0, 0, %5$s
FROM DUAL WHERE @formId IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` WHERE `name` = %1$s)
SQL,
            $setting,
            $this->connection->quote(serialize(false)),
            $this->connection->quote(self::TEXTS[0]),
            $this->connection->quote(self::TEXTS[1]),
            $this->connection->quote(serialize([]))
        ));
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT e.`id`, l.`id`, %2$s, %3$s FROM `s_core_config_elements` e, `s_core_locales` l
WHERE e.`name` = %1$s AND l.`locale` = 'en_GB'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_element_translations` t WHERE t.`element_id` = e.`id` AND t.`locale_id` = l.`id`)
SQL,
            $setting,
            $this->connection->quote(self::TEXTS[2]),
            $this->connection->quote(self::TEXTS[3])
        ));
        if ($modus === self::MODUS_INSTALL) {
            return;
        }
        $this->addSql(sprintf(
            <<<'SQL'
INSERT IGNORE INTO `s_core_config_values` (`element_id`, `shop_id`, `value`)
SELECT e.`id`, 1, %2$s FROM `s_core_config_elements` e WHERE e.`name` = %1$s
SQL,
            $setting,
            $this->connection->quote(serialize(true))
        ));
    }
}
