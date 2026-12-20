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
 * Import and export of articles (docs/ROADMAP.md, "Import und Export von Artikeln"; docs/BACKEND-ARCHITEKTUR.md).
 *
 * - The runs of the mass editing (migration 3120) also hold the runs of the import and the export: column "type"
 *   ("mass_edit", "import", "export") of s_nuevo5_article_mass_edit_runs; the rows get the cells of the file
 *   ("data") and the result of the test run ("plan", "result"; "main_number": the main variant a new row creates or
 *   adds a variant to, for later rows of the file).
 * - s_nuevo5_article_import_templates: assignment of the columns of a file to the fields, with the format options.
 * - Privileges "import" and "export" of the resource "articlelist"; import requires "article"/"save" as well.
 * - Basic settings in the form "Artikel-Import und -Export": size of a file, rows of an import, rows of an export.
 *
 * The values are literals: the updater runs migrations without the autoloader of the shop. They are compared with
 * the constants of Nuevo5\AdminApi\ImportExport\ImportExportSettings by a test.
 */
class Migrations_Migration3180 extends AbstractMigration
{
    /**
     * name => [default, minimum, maximum, label (de), description (de), label (en), description (en)]
     */
    public const SETTINGS = [
        'nuevo5ArticleImportMaxFileSize' => [
            20, 1, 500,
            'Größte Datei für den Import (MB)',
            'Größere CSV- oder XLSX-Dateien werden beim Hochladen abgewiesen. Die Grenzen des Servers (upload_max_filesize, post_max_size) gelten zusätzlich.',
            'Largest file for the import (MB)',
            'Larger CSV or XLSX files are refused when uploading. The limits of the server (upload_max_filesize, post_max_size) apply in addition.',
        ],
        'nuevo5ArticleImportMaxRows' => [
            10000, 1, 50000,
            'Höchstens Zeilen je Import',
            'Dateien mit mehr Zeilen (ohne Kopfzeile) werden abgewiesen. Große Dateien lassen sich aufteilen.',
            'Rows per import at most',
            'Files with more rows (without the header) are refused. Large files can be split.',
        ],
        'nuevo5ArticleExportMaxRows' => [
            10000, 1, 50000,
            'Höchstens Zeilen je Export',
            'Ein Export mit mehr Treffern wird abgewiesen; Filter enger fassen.',
            'Rows per export at most',
            'An export with more hits is refused; narrow the filter.',
        ],
    ];

    public function up($modus)
    {
        $this->addSql("ALTER TABLE `s_nuevo5_article_mass_edit_runs` ADD COLUMN `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'mass_edit' AFTER `id`, ADD KEY `type` (`type`, `id`)");
        $this->addSql('ALTER TABLE `s_nuevo5_article_mass_edit_items` ADD COLUMN `data` longtext COLLATE utf8mb4_unicode_ci DEFAULT NULL, ADD COLUMN `plan` tinyint(1) DEFAULT NULL, ADD COLUMN `result` longtext COLLATE utf8mb4_unicode_ci DEFAULT NULL, ADD COLUMN `main_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL, ADD KEY `main_number` (`run_id`, `main_number`(100))');

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_article_import_templates` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mapping` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `changed_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        // Privileges of the article overview, as doMultiEdit (migration 372) and its requirements (migration 1632)
        $this->addSql(<<<'SQL'
SET @resourceId = (SELECT `id` FROM `s_core_acl_resources` WHERE `name` = 'articlelist' LIMIT 1)
SQL);
        foreach (['import', 'export'] as $privilege) {
            $this->addSql(sprintf(
                'INSERT INTO `s_core_acl_privileges` (`resourceID`, `name`) SELECT @resourceId, %1$s FROM DUAL
                 WHERE @resourceId IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `s_core_acl_privileges` WHERE `resourceID` = @resourceId AND `name` = %1$s)',
                $this->connection->quote($privilege)
            ));
        }
        foreach ([['import', 'articlelist', 'read'], ['import', 'article', 'save'], ['export', 'articlelist', 'read']] as [$privilege, $resource, $required]) {
            $this->addSql(sprintf(
                <<<'SQL'
INSERT IGNORE INTO `s_core_acl_privilege_requirements` (`privilege_id`, `required_privilege_id`)
SELECT p.`id`, rp.`id` FROM `s_core_acl_privileges` p
INNER JOIN `s_core_acl_resources` r ON r.`id` = p.`resourceID` AND r.`name` = 'articlelist'
INNER JOIN `s_core_acl_resources` rr ON rr.`name` = %s
INNER JOIN `s_core_acl_privileges` rp ON rp.`resourceID` = rr.`id` AND rp.`name` = %s
WHERE p.`name` = %s
SQL,
                $this->connection->quote($resource),
                $this->connection->quote($required),
                $this->connection->quote($privilege)
            ));
        }

        // Basic settings
        $this->addSql(<<<'SQL'
SET @parentFormId = (SELECT `id` FROM `s_core_config_forms` WHERE `name` = 'Other' AND `parent_id` IS NULL LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_forms` (`parent_id`, `name`, `label`, `description`, `position`, `plugin_id`)
SELECT @parentFormId, 'Nuevo5ArticleImportExport', 'Artikel-Import und -Export', NULL, 0, NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_core_config_forms` WHERE `name` = 'Nuevo5ArticleImportExport')
SQL);
        $this->addSql(<<<'SQL'
SET @formId = (SELECT `id` FROM `s_core_config_forms` WHERE `name` = 'Nuevo5ArticleImportExport' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_form_translations` (`form_id`, `locale_id`, `label`, `description`)
SELECT @formId, l.`id`, 'Article import and export', NULL FROM `s_core_locales` l
WHERE l.`locale` = 'en_GB' AND @formId IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_form_translations` t WHERE t.`form_id` = @formId AND t.`locale_id` = l.`id`)
SQL);
        $position = 0;
        foreach (self::SETTINGS as $name => [$default, $min, $max, $labelDe, $descriptionDe, $labelEn, $descriptionEn]) {
            $position += 10;
            $this->addSql(sprintf(
                <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT @formId, %1$s, %2$s, %3$s, %4$s, 'number', 0, %5$d, 0, %6$s
FROM DUAL WHERE @formId IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` WHERE `name` = %1$s)
SQL,
                $this->connection->quote($name),
                $this->connection->quote(serialize($default)),
                $this->connection->quote($labelDe),
                $this->connection->quote($descriptionDe),
                $position,
                $this->connection->quote(serialize(['minValue' => $min, 'maxValue' => $max]))
            ));
            $this->addSql(sprintf(
                <<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT e.`id`, l.`id`, %2$s, %3$s FROM `s_core_config_elements` e, `s_core_locales` l
WHERE e.`name` = %1$s AND l.`locale` = 'en_GB'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_element_translations` t WHERE t.`element_id` = e.`id` AND t.`locale_id` = l.`id`)
SQL,
                $this->connection->quote($name),
                $this->connection->quote($labelEn),
                $this->connection->quote($descriptionEn)
            ));
        }
    }
}
