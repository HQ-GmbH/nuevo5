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
 * Protection and log of the documents of orders (Nuevo5\Components\Document):
 * - s_nuevo5_document_log: who created, sent, downloaded and exported a document and when. No foreign key, the log
 *   outlives documents, orders and accounts.
 * - s_nuevo5_documents: checksums of the files of a new document and the invoice it refers to.
 * - Basic setting "nuevo5DocumentLogYears" in the form "Log": how long the log is kept.
 * - Number range "doc_3" for cancellations, if it is missing. An existing one stays as it is.
 * Existing documents are not changed. Repeating the migration changes nothing.
 */
class Migrations_Migration3343 extends AbstractMigration
{
    public const SETTING = 'nuevo5DocumentLogYears';

    public const LABEL_DE = 'Protokoll der Belege aufbewahren (Jahre)';

    public const DESCRIPTION_DE = 'Wer einen Beleg wann erstellt, versendet, heruntergeladen und exportiert hat. Die Frist beginnt mit dem Ende des Kalenderjahres; danach löscht der Cronjob „Aufräumen“ die Einträge. Werte von 1 bis 7 gelten als 8 Jahre. 0 = nie löschen. Stimme die Frist mit deiner Steuerberatung ab.';

    public const LABEL_EN = 'Keep the log of documents (years)';

    public const DESCRIPTION_EN = 'Who created, sent, downloaded and exported a document and when. The period starts at the end of the calendar year; afterwards the clean-up cron job deletes the entries. Values from 1 to 7 count as 8 years. 0 = never delete. Check the period with your tax adviser.';

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_document_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `document_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `document_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `type_id` int(11) NOT NULL,
  `type_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `action` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `origin` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `reference` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `document_id` (`document_id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_documents` (
  `document_id` int(11) NOT NULL,
  `reference_document_id` int(11) DEFAULT NULL,
  `reference_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `pdf_sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `xml_sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`document_id`),
  KEY `pdf_sha256` (`pdf_sha256`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        // As migration 3095, for shops whose range was removed since then
        $this->addSql("INSERT IGNORE INTO `s_order_number` (`number`, `name`, `desc`) VALUES (40000, 'doc_3', 'Stornorechnungen')");

        $setting = $this->connection->quote(self::SETTING);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT f.`id`, %1$s, 'i:10;', %2$s, %3$s, 'number', 0, 12, 0, %4$s
FROM `s_core_config_forms` f
WHERE f.`name` = 'Log' AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
LIMIT 1
SQL,
            $setting,
            $this->connection->quote(self::LABEL_DE),
            $this->connection->quote(self::DESCRIPTION_DE),
            $this->connection->quote(serialize(['minValue' => 0, 'maxValue' => 100]))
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
    }
}
