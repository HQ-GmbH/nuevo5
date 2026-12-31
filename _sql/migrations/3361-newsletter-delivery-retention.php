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
 * Newsletters: some days after the end of the sending, the deliveries of the single recipients are replaced by their sums
 * (docs/backend/newsletters.md).
 *
 * - s_nuevo5_newsletter_delivery_sums: one row for each newsletter whose deliveries were replaced.
 * - Basic setting "nuevo5NewsletterDeliveryDays" in the form "Newsletter": 90 days for new shops, 0 means never. Existing
 *   shops keep their deliveries until the operator decides, because deleting them cannot be undone.
 *
 * The values are literals: the updater runs migrations without the autoloader of the shop. They are compared with the
 * constants of Nuevo5\Components\Newsletter by a test. Repeating the migration changes nothing.
 */
class Migrations_Migration3361 extends AbstractMigration
{
    public const SETTING = 'nuevo5NewsletterDeliveryDays';

    /**
     * [label (de), description (de), label (en), description (en)]
     */
    public const TEXTS = [
        'Zustelldaten je Empfänger aufbewahren (Tage)',
        'So viele Tage nach dem Ende des Versands ersetzt der Shop die Zustelldaten der einzelnen Empfänger durch Summen. Die Auswertung bleibt gleich. Danach lässt sich der Newsletter nicht mehr erneut verschicken, nur noch duplizieren. 0 = nie.',
        'Keep delivery data of each recipient (days)',
        'This many days after the end of the sending, the shop replaces the delivery data of the single recipients by sums. The evaluation stays the same. After that the newsletter cannot be sent again, only duplicated. 0 = never.',
    ];

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_newsletter_delivery_sums` (
  `newsletter_id` int(11) NOT NULL,
  `sent` int(11) unsigned NOT NULL,
  `failed` int(11) unsigned NOT NULL,
  `skipped` int(11) unsigned NOT NULL,
  `unclear` int(11) unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`newsletter_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $setting = $this->connection->quote(self::SETTING);
        if ($modus !== self::MODUS_INSTALL) {
            // Only together with the setting: a value the operator removed later does not come back
            $this->addSql(sprintf('SET @nuevo5IsNew = NOT EXISTS (SELECT 1 FROM `s_core_config_elements` WHERE `name` = %s)', $setting));
        }
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT f.`id`, %1$s, 'i:90;', %2$s, %3$s, 'number', 0, 0, 0, %4$s
FROM `s_core_config_forms` f
WHERE f.`name` = 'Newsletter'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
LIMIT 1
SQL,
            $setting,
            $this->connection->quote(self::TEXTS[0]),
            $this->connection->quote(self::TEXTS[1]),
            $this->connection->quote(serialize(['minValue' => 0]))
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
        if ($modus !== self::MODUS_INSTALL) {
            $this->addSql(sprintf(
                "INSERT IGNORE INTO `s_core_config_values` (`element_id`, `shop_id`, `value`) SELECT e.`id`, 1, 'i:0;' FROM `s_core_config_elements` e WHERE e.`name` = %s AND @nuevo5IsNew = 1",
                $setting
            ));
        }
    }
}
