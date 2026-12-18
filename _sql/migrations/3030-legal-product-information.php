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
 * Legal information for shops (docs/ROADMAP.md, phase R): GPSR manufacturer data and safety notes (R4),
 * legal guarantee notice and durability guarantee label (R2), authenticity notice for reviews (R8).
 *
 * Adds attributes (visible in the backend attribute fields) and a configuration form. All features are off by default.
 */
class Migrations_Migration3030 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_supplier_attributes` ADD COLUMN `nuevo5_gpsr_name` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_supplier_attributes` ADD COLUMN `nuevo5_gpsr_address` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_supplier_attributes` ADD COLUMN `nuevo5_gpsr_email` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_supplier_attributes` ADD COLUMN `nuevo5_gpsr_rp_name` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_supplier_attributes` ADD COLUMN `nuevo5_gpsr_rp_address` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_supplier_attributes` ADD COLUMN `nuevo5_gpsr_rp_email` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_attributes` ADD COLUMN `nuevo5_gpsr_identifier` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_attributes` ADD COLUMN `nuevo5_gpsr_warnings` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_attributes` ADD COLUMN `nuevo5_guarantee_years` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_attributes` ADD COLUMN `nuevo5_guarantee_label` TEXT NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_supplier_attributes', 'nuevo5_gpsr_name', 'string', 101, 0, 1, 0, 'GPSR Art. 19 Buchst. a: eingetragener Name, Handelsname oder Handelsmarke des Herstellers (leer = Herstellername)', '', 'Hersteller: Name, Handelsname oder Handelsmarke', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_supplier_attributes', 'nuevo5_gpsr_address', 'text', 102, 0, 1, 0, 'GPSR Art. 19 Buchst. a: Postanschrift, unter der der Hersteller erreichbar ist', '', 'Hersteller: Postanschrift', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_supplier_attributes', 'nuevo5_gpsr_email', 'string', 103, 0, 1, 0, 'GPSR Art. 19 Buchst. a: E-Mail-Adresse oder andere elektronische Adresse des Herstellers', '', 'Hersteller: elektronische Adresse', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_supplier_attributes', 'nuevo5_gpsr_rp_name', 'string', 104, 0, 1, 0, 'GPSR Art. 19 Buchst. b: nur ausfüllen, wenn der Hersteller nicht in der Union niedergelassen ist', '', 'Verantwortliche Person in der EU: Name', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_supplier_attributes', 'nuevo5_gpsr_rp_address', 'text', 105, 0, 1, 0, 'GPSR Art. 19 Buchst. b', '', 'Verantwortliche Person in der EU: Postanschrift', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_supplier_attributes', 'nuevo5_gpsr_rp_email', 'string', 106, 0, 1, 0, 'GPSR Art. 19 Buchst. b', '', 'Verantwortliche Person in der EU: elektronische Adresse', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_attributes', 'nuevo5_gpsr_identifier', 'string', 101, 1, 1, 0, 'GPSR Art. 19 Buchst. c: weitere Angaben zur eindeutigen Identifizierung des Produkts (Abbildung und Produktart stammen aus den Artikeldaten)', '', 'Produktkennung (Typ, Charge, Serien- oder Modellnummer)', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_attributes', 'nuevo5_gpsr_warnings', 'text', 102, 1, 1, 0, 'GPSR Art. 19 Buchst. d: Warnhinweise und Sicherheitsinformationen in einer für Verbraucher leicht verständlichen Sprache (Sprache des Verkaufslands)', '', 'Warn- und Sicherheitshinweise', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_attributes', 'nuevo5_guarantee_years', 'string', 103, 0, 1, 0, 'Nur bei einer unentgeltlichen Haltbarkeitsgarantie von mehr als zwei Jahren für die gesamte Ware, z. B. 5 oder 3,5', '', 'Haltbarkeitsgarantie des Herstellers (Jahre)', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_attributes', 'nuevo5_guarantee_label', 'string', 104, 0, 1, 0, 'Pfad zur Bilddatei der Kennzeichnung nach Anhang II der Durchführungsverordnung (EU) 2025/1960, farbig; nur Jahre (XX), Marke und Modell sind editierbar, Schrift Inter. Ein Bild je Artikel, lokal abgelegt, z. B. media/image/garantie-5.png', '', 'Garantie-Label (Bildpfad)', NULL)
SQL);

        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_supplier_attributes` ADD COLUMN `nuevo5_gpsr_outside_eu` INT(1) NULL DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_attribute_configuration` (`table_name`, `column_name`, `column_type`, `position`, `translatable`, `display_in_backend`, `custom`, `help_text`, `support_text`, `label`, `entity`) VALUES ('s_articles_supplier_attributes', 'nuevo5_gpsr_outside_eu', 'boolean', 107, 0, 1, 0, 'Hersteller ist nicht in der Union niedergelassen: dann ist die verantwortliche Person in der EU Pflicht (Art. 19 Buchst. b)', '', 'Hersteller außerhalb der EU niedergelassen', NULL)
SQL);
        $this->addSql(<<<'SQL'
SET @parentId = (SELECT id FROM s_core_config_forms WHERE name = 'Frontend' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_forms` (`parent_id`, `name`, `label`, `description`, `position`, `plugin_id`)
VALUES (@parentId, 'Nuevo5LegalInfo', 'Rechtliche Produktinformationen', 'Pflichtangaben für Onlineshops: Gewährleistungshinweis und Garantie-Label, Herstellerangaben (GPSR), Echtheit von Bewertungen. Alle Funktionen sind standardmäßig ausgeschaltet. Keine Rechtsberatung.', 120, NULL)
SQL);
        $this->addSql(<<<'SQL'
SET @formId = (SELECT id FROM s_core_config_forms WHERE name = 'Nuevo5LegalInfo' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_form_translations` (`form_id`, `locale_id`, `label`, `description`)
VALUES (@formId, 2, 'Legal product information', 'Mandatory information for online shops: legal guarantee notice and guarantee label, manufacturer details (GPSR), authenticity of reviews. All features are off by default. Not legal advice.')
SQL);

        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5GuaranteeNoticeActive', 'b:0;', 'Hinweis auf gesetzliche Gewährleistung anzeigen', 'Zeigt die harmonisierte Mitteilung zum gesetzlichen Gewährleistungsrecht (Durchführungsverordnung (EU) 2025/1960) auf der Produktseite und auf der letzten Bestellseite an. Gilt ab 27.09.2026 für Verträge mit Verbrauchern über Waren (zu verifizieren: Ausnahmen nach § 312 Abs. 2 BGB).', 'boolean', 0, 1, 1, NULL)
SQL);
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT id FROM s_core_config_elements WHERE form_id = @formId AND name = 'nuevo5GuaranteeNoticeActive' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, 2, 'Show legal guarantee notice', 'Shows the harmonised notice on the legal guarantee (Implementing Regulation (EU) 2025/1960) on the product page and on the last order page.')
SQL);

        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5GuaranteeNoticeImage', 's:0:"";', 'Gewährleistungshinweis: Bildpfad', 'Pfad zur farbigen Grafik der Mitteilung aus Anhang I der Durchführungsverordnung (EU) 2025/1960 (deutsche Fassung), lokal im Shop abgelegt, z. B. media/image/eu-gewaehrleistung.png. Kein Element ist editierbar. Anleitung: Handbuch, Rechtliche Produktinformationen.', 'text', 0, 2, 1, NULL)
SQL);
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT id FROM s_core_config_elements WHERE form_id = @formId AND name = 'nuevo5GuaranteeNoticeImage' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, 2, 'Guarantee notice: image path', 'Path to the unmodified colour EU template of the notice, stored locally in the shop.')
SQL);

        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5GuaranteeNoticeAlt', 's:0:"";', 'Gewährleistungshinweis: Textalternative', 'Wortgleiche Textfassung der Mitteilung für Screenreader (alt-Text), aus der EU-Vorlage übernommen. Leer = allgemeine Beschriftung.', 'textarea', 0, 3, 1, NULL)
SQL);
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT id FROM s_core_config_elements WHERE form_id = @formId AND name = 'nuevo5GuaranteeNoticeAlt' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, 2, 'Guarantee notice: text alternative', 'Verbatim text of the notice for screen readers, taken from the EU template.')
SQL);

        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5GuaranteeLabelActive', 'b:0;', 'Garantie-Label für Haltbarkeitsgarantien anzeigen', 'Zeigt bei Artikeln mit gepflegtem Garantie-Label (Artikelattribut) das Label neben dem Produktbild und auf der letzten Bestellseite an.', 'boolean', 0, 4, 1, NULL)
SQL);
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT id FROM s_core_config_elements WHERE form_id = @formId AND name = 'nuevo5GuaranteeLabelActive' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, 2, 'Show durability guarantee label', 'Shows the label next to the product image and on the last order page for articles with a maintained label.')
SQL);

        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5GpsrActive', 'b:0;', 'Herstellerangaben und Sicherheitshinweise anzeigen (GPSR)', 'Zeigt auf der Produktseite Herstellerangaben, ggf. verantwortliche Person in der EU, Produktkennung sowie Warn- und Sicherheitshinweise nach Art. 19 der Verordnung (EU) 2023/988 an. Die Daten werden am Hersteller und am Artikel (Attribute) gepflegt.', 'boolean', 0, 5, 1, NULL)
SQL);
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT id FROM s_core_config_elements WHERE form_id = @formId AND name = 'nuevo5GpsrActive' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, 2, 'Show manufacturer details and safety information (GPSR)', 'Shows manufacturer details, the EU responsible person, product identifier and warnings on the product page (Art. 19 Regulation (EU) 2023/988).')
SQL);

        $options = serialize([
            'editable' => false,
            'store' => [
                ['none', 'Kein Hinweis anzeigen'],
                ['not_checked', 'Standardtext (Echtheit wird nicht geprüft)'],
                ['custom', 'Eigener Text'],
            ],
        ]);
        $this->addSql(strtr(<<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5ReviewAuthenticityMode', 's:4:"none";', 'Echtheit von Bewertungen: Hinweis', 'Hinweis nach § 5b Abs. 3 UWG, ob und wie die Echtheit der Kundenbewertungen sichergestellt wird. „Eigener Text“ verwenden, wenn Bewertungen geprüft werden; der Text muss der tatsächlichen Praxis entsprechen.', 'select', 0, 6, 1, :options)
SQL, [':options' => "'" . str_replace("'", "''", $options) . "'"]));
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT id FROM s_core_config_elements WHERE form_id = @formId AND name = 'nuevo5ReviewAuthenticityMode' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, 2, 'Review authenticity: notice', 'Notice on whether and how the authenticity of reviews is ensured (section 5b(3) UWG). Use "custom text" if reviews are checked; the text must match the actual practice.')
SQL);

        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5ReviewAuthenticityText', 's:0:"";', 'Echtheit von Bewertungen: eigener Text', 'Wird bei Modus „Eigener Text“ über den Bewertungen angezeigt. Beschreibt, wie sichergestellt wird, dass Bewertungen von Verbrauchern stammen, die die Ware tatsächlich erworben oder genutzt haben.', 'textarea', 0, 7, 1, NULL)
SQL);
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT id FROM s_core_config_elements WHERE form_id = @formId AND name = 'nuevo5ReviewAuthenticityText' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, 2, 'Review authenticity: custom text', 'Shown above the reviews in mode "custom text".')
SQL);
    }
}
