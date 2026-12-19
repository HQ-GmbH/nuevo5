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
 * Retention period of the runs of the mass editing (docs/BACKEND-ARCHITEKTUR.md, C3c12; decision of the project
 * lead 2026-12-19):
 * - basic setting "nuevo5MassEditRetentionDays" in the form "Mehrfachänderung" (default 90 days, 0 = never),
 * - daily cron job "Nuevo5MassEditCleanup" that deletes older runs with their backups
 *   (Nuevo5\AdminApi\Article\MassEditRunCleaner).
 */
class Migrations_Migration3121 extends AbstractMigration
{
    public const LABEL_DE = 'Läufe der Massenbearbeitung aufbewahren (Tage)';

    public const DESCRIPTION_DE = 'Läufe der Massenbearbeitung im neuen Backend werden mit ihren Sicherungen so viele Tage nach dem Abschluss (bzw. nach dem Anlegen, wenn sie nie abgeschlossen wurden) automatisch gelöscht; danach lassen sie sich nicht mehr wiederherstellen. Läufe, die gerade wiederhergestellt werden, bleiben. 0 = nie löschen.';

    public const LABEL_EN = 'Keep runs of the mass editing (days)';

    public const DESCRIPTION_EN = 'Runs of the mass editing in the new backend are deleted with their backups this many days after they were finished (or created, if never finished); they can no longer be restored afterwards. Runs being restored are kept. 0 = never delete.';

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
SET @parentFormId = (SELECT `id` FROM `s_core_config_forms` WHERE `name` = 'Other' AND `parent_id` IS NULL LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_forms` (`parent_id`, `name`, `label`, `description`, `position`, `plugin_id`)
SELECT @parentFormId, 'MultiEdit', 'Mehrfachänderung', NULL, 0, NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_config_forms` WHERE `name` = 'MultiEdit')
SQL);
        $this->addSql(<<<'SQL'
SET @formId = (SELECT `id` FROM `s_core_config_forms` WHERE `name` = 'MultiEdit' LIMIT 1)
SQL);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT @formId, 'nuevo5MassEditRetentionDays', 'i:90;', %s, %s, 'number', 0, 10, 0, %s
FROM DUAL WHERE @formId IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` WHERE `name` = 'nuevo5MassEditRetentionDays')
SQL,
            $this->connection->quote(self::LABEL_DE),
            $this->connection->quote(self::DESCRIPTION_DE),
            $this->connection->quote(serialize(['minValue' => 0, 'maxValue' => 36500]))
        ));
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT `id` FROM `s_core_config_elements` WHERE `name` = 'nuevo5MassEditRetentionDays' LIMIT 1)
SQL);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT @elementId, l.`id`, %s, %s FROM `s_core_locales` l
WHERE l.`locale` = 'en_GB' AND @elementId IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_element_translations` t WHERE t.`element_id` = @elementId AND t.`locale_id` = l.`id`)
SQL,
            $this->connection->quote(self::LABEL_EN),
            $this->connection->quote(self::DESCRIPTION_EN)
        ));

        $this->addSql(<<<'SQL'
INSERT INTO `s_crontab` (`name`, `action`, `elementID`, `data`, `next`, `start`, `interval`, `active`, `disable_on_error`, `end`, `inform_template`, `inform_mail`, `pluginID`)
SELECT 'Mass editing: delete old runs', 'Nuevo5MassEditCleanup', NULL, '', NOW(), NULL, 86400, 1, 0, NOW(), '', '', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_crontab` WHERE `action` = 'Nuevo5MassEditCleanup')
SQL);
    }
}
