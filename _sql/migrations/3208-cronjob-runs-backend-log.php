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
 * Cron jobs and logs in the new backend (docs/backend/system-info.md):
 *
 * - s_nuevo5_cronjob_runs: which run of a cron job holds the lock of the job. A run whose process ended without
 *   finishing can be recognized by it and be released safely.
 * - Basic setting "nuevo5BackendLogDays" in the form "Log": how long the backend log is kept. The cron job "Clearing"
 *   deleted older entries after a fixed period of 30 days; this stays the default.
 */
class Migrations_Migration3208 extends AbstractMigration
{
    public const SETTING = 'nuevo5BackendLogDays';

    public const LABEL_DE = 'Backend-Protokoll aufbewahren (Tage)';

    public const DESCRIPTION_DE = 'Ältere Einträge des Backend-Protokolls löscht der Cronjob „Aufräumen“. 0 = nie löschen.';

    public const LABEL_EN = 'Keep the backend log (days)';

    public const DESCRIPTION_EN = 'The clean-up cron job deletes older entries of the backend log. 0 = never delete.';

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_cronjob_runs` (
  `cronjob_id` int(11) NOT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`cronjob_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT f.`id`, %1$s, 'i:30;', %2$s, %3$s, 'number', 0, 10, 0, %4$s
FROM `s_core_config_forms` f
WHERE f.`name` = 'Log'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
LIMIT 1
SQL,
            $this->connection->quote(self::SETTING),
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
            $this->connection->quote(self::SETTING),
            $this->connection->quote(self::LABEL_EN),
            $this->connection->quote(self::DESCRIPTION_EN)
        ));
    }
}
