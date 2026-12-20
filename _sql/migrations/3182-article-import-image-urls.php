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
 * Images of the article import from external addresses (decision of the project lead 2026-12-20): basic setting
 * "nuevo5ArticleImportImageUrls" in the form "Artikel-Import und -Export", default off. Without it the import takes
 * images only from the media manager.
 *
 * The values are literals: the updater runs migrations without the autoloader of the shop. They are compared with
 * the constants of Nuevo5\AdminApi\ImportExport\ImportExportSettings by a test.
 */
class Migrations_Migration3182 extends AbstractMigration
{
    public const SETTING = 'nuevo5ArticleImportImageUrls';

    /**
     * [label (de), description (de), label (en), description (en)]
     */
    public const TEXTS = [
        'Bilder von Internetadressen laden',
        'Erlaubt in der Spalte „Bilder“ des Artikel-Imports http- und https-Adressen. Der Shop lädt die Bilder dann selbst herunter: nur öffentliche Adressen (keine des eigenen Netzes), höchstens 3 Weiterleitungen, 20 Sekunden, Größe und Dateityp wie beim Hochladen. Aus: nur Bilder aus der Medienverwaltung.',
        'Load images from internet addresses',
        'Allows http and https addresses in the column "images" of the article import. The shop then downloads the images itself: public addresses only (none of its own network), at most 3 redirects, 20 seconds, size and file type as for uploads. Off: images from the media manager only.',
    ];

    public function up($modus)
    {
        $this->addSql("SET @formId = (SELECT `id` FROM `s_core_config_forms` WHERE `name` = 'Nuevo5ArticleImportExport' LIMIT 1)");
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT @formId, %1$s, %2$s, %3$s, %4$s, 'boolean', 0, 40, 0, %5$s
FROM DUAL WHERE @formId IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` WHERE `name` = %1$s)
SQL,
            $this->connection->quote(self::SETTING),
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
            $this->connection->quote(self::SETTING),
            $this->connection->quote(self::TEXTS[2]),
            $this->connection->quote(self::TEXTS[3])
        ));
    }
}
