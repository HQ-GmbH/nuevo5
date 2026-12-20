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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Background processing of the runs of the mass editing, the import and the export of articles (decision of the
 * project lead 2026-12-20; docs/BACKEND-ARCHITEKTUR.md, "Hintergrundverarbeitung der Läufe"):
 *
 * - s_nuevo5_article_mass_edit_runs: "background" (1 = the background worker continues the run), "background_error"
 *   (why the worker stopped a run). Existing runs keep 0, so runs paused in the browser do not continue by themselves.
 * - s_nuevo5_background_worker: when the cron job and the console worker last worked (hint in the backend if no
 *   worker runs).
 * - Cron job "Nuevo5BackgroundRuns" every minute.
 * - Basic setting "nuevo5BackgroundRunsCronSeconds" in the form "Hintergrundverarbeitung": working time per call
 *   of the cron job.
 *
 * The values are literals: the updater runs migrations without the autoloader of the shop. They are compared with
 * the constants of Nuevo5\AdminApi\Runs\BackgroundRuns by a test.
 */
class Migrations_Migration3181 extends AbstractMigration
{
    public const SETTING = 'nuevo5BackgroundRunsCronSeconds';

    /**
     * [default, minimum, maximum, label (de), description (de), label (en), description (en)]
     */
    public const SETTING_VALUES = [
        45, 5, 600,
        'Arbeitszeit je Aufruf des Cronjobs (Sekunden)',
        'Der Cronjob „Hintergrundverarbeitung“ (jede Minute) setzt Massenbearbeitungen, Importe und Exporte so lange fort und endet dann; der nächste Aufruf macht weiter. Höchstens so viel wie max_execution_time von PHP auf der Konsole; unter 60 Sekunden, damit sich die Aufrufe nicht stauen.',
        'Working time per call of the cron job (seconds)',
        'The cron job "Background processing" (every minute) continues mass editing, imports and exports this long and then ends; the next call continues. At most the max_execution_time of PHP on the console; below 60 seconds so that the calls do not pile up.',
    ];

    public function up($modus)
    {
        $this->addSql('ALTER TABLE `s_nuevo5_article_mass_edit_runs` ADD COLUMN `background` tinyint(1) NOT NULL DEFAULT 0 AFTER `status`, ADD COLUMN `background_error` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `background`, ADD KEY `background` (`background`, `id`)');

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_background_worker` (
  `name` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `runs` int(11) unsigned NOT NULL DEFAULT 0,
  `rows` int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
INSERT INTO `s_crontab` (`name`, `action`, `elementID`, `data`, `next`, `start`, `interval`, `active`, `disable_on_error`, `end`, `inform_template`, `inform_mail`, `pluginID`)
SELECT 'Background processing (mass editing, import, export)', 'Nuevo5BackgroundRuns', NULL, '', NOW(), NULL, 60, 1, 0, NOW(), '', '', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_crontab` WHERE `action` = 'Nuevo5BackgroundRuns')
SQL);

        [$default, $min, $max, $labelDe, $descriptionDe, $labelEn, $descriptionEn] = self::SETTING_VALUES;
        $this->addSql(<<<'SQL'
SET @parentFormId = (SELECT `id` FROM `s_core_config_forms` WHERE `name` = 'Other' AND `parent_id` IS NULL LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_forms` (`parent_id`, `name`, `label`, `description`, `position`, `plugin_id`)
SELECT @parentFormId, 'Nuevo5BackgroundRuns', 'Hintergrundverarbeitung', NULL, 0, NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_config_forms` WHERE `name` = 'Nuevo5BackgroundRuns')
SQL);
        $this->addSql(<<<'SQL'
SET @formId = (SELECT `id` FROM `s_core_config_forms` WHERE `name` = 'Nuevo5BackgroundRuns' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_form_translations` (`form_id`, `locale_id`, `label`, `description`)
SELECT @formId, l.`id`, 'Background processing', NULL FROM `s_core_locales` l
WHERE l.`locale` = 'en_GB' AND @formId IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_form_translations` t WHERE t.`form_id` = @formId AND t.`locale_id` = l.`id`)
SQL);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT @formId, %1$s, %2$s, %3$s, %4$s, 'number', 0, 10, 0, %5$s
FROM DUAL WHERE @formId IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` WHERE `name` = %1$s)
SQL,
            $this->connection->quote(self::SETTING),
            $this->connection->quote(serialize($default)),
            $this->connection->quote($labelDe),
            $this->connection->quote($descriptionDe),
            $this->connection->quote(serialize(['minValue' => $min, 'maxValue' => $max]))
        ));
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT e.`id`, l.`id`, %2$s, %3$s FROM `s_core_config_elements` e, `s_core_locales` l
WHERE e.`name` = %1$s AND l.`locale` = 'en_GB'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_element_translations` t WHERE t.`element_id` = e.`id` AND t.`locale_id` = l.`id`)
SQL,
            $this->connection->quote(self::SETTING),
            $this->connection->quote($labelEn),
            $this->connection->quote($descriptionEn)
        ));
    }
}
