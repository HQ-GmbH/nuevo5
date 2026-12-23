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
 * Basic setting "nuevo5ExportLogDays" in the form "Log": how long the backend log keeps the entries about exports of
 * personal data. New shops keep them for 365 days. Existing shops go on with the period of the backend log, which
 * applied to these entries until now, until the operator sets another one. Repeating the migration changes nothing.
 */
class Migrations_Migration3227 extends AbstractMigration
{
    public const SETTING = 'nuevo5ExportLogDays';

    public const LABEL_DE = 'Protokoll der Exporte aufbewahren (Tage)';

    public const DESCRIPTION_DE = 'Wer Listen mit personenbezogenen Daten exportiert hat. Ältere Einträge löscht der Cronjob „Aufräumen“. 0 = nie löschen.';

    public const LABEL_EN = 'Keep the log of exports (days)';

    public const DESCRIPTION_EN = 'Who exported lists with personal data. The clean-up cron job deletes older entries. 0 = never delete.';

    public function up($modus)
    {
        $setting = $this->connection->quote(self::SETTING);
        $this->addSql(sprintf('SET @settingIsNew = (SELECT NOT EXISTS (SELECT 1 FROM `s_core_config_elements` WHERE `name` = %s))', $setting));
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT f.`id`, %1$s, 'i:365;', %2$s, %3$s, 'number', 0, 11, 0, %4$s
FROM `s_core_config_forms` f
WHERE f.`name` = 'Log' AND @settingIsNew = 1
LIMIT 1
SQL,
            $setting,
            $this->connection->quote(self::LABEL_DE),
            $this->connection->quote(self::DESCRIPTION_DE),
            $this->connection->quote(serialize(['minValue' => 0, 'maxValue' => 36500]))
        ));
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT e.`id`, l.`id`, %2$s, %3$s FROM `s_core_config_elements` e, `s_core_locales` l
WHERE e.`name` = %1$s AND l.`locale` = 'en_GB'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_element_translations` t WHERE t.`element_id` = e.`id` AND t.`locale_id` = l.`id`)
SQL,
            $setting,
            $this->connection->quote(self::LABEL_EN),
            $this->connection->quote(self::DESCRIPTION_EN)
        ));
        if ($modus === self::MODUS_INSTALL) {
            return;
        }
        $this->addSql(sprintf(
            <<<'SQL'
INSERT IGNORE INTO `s_core_config_values` (`element_id`, `shop_id`, `value`)
SELECT e.`id`, 1, COALESCE(v.`value`, l.`value`)
FROM `s_core_config_elements` e
INNER JOIN `s_core_config_elements` l ON l.`name` = 'nuevo5BackendLogDays'
LEFT JOIN `s_core_config_values` v ON v.`element_id` = l.`id` AND v.`shop_id` = 1
WHERE e.`name` = %s AND @settingIsNew = 1
SQL,
            $setting
        ));
    }
}
