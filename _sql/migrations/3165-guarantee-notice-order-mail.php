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
 * Roadmap R2: guarantee notice and durability guarantee labels as PDF with the order confirmation mail
 * (Nuevo5\Components\Legal\GuaranteeNoticeAttachment).
 *
 * - New switch "nuevo5GuaranteeNoticeOrderMail" in the form "Rechtliche Produktinformationen". It is on, but has an
 *   effect only if the notice or the labels are shown in the shop (both off by default), so the feature stays off
 *   until the operator switches R2 on.
 * - Descriptions of the R2 switches with the verified German provisions (Art. 246a § 1 Abs. 1 Satz 1 Nr. 11 and 11a
 *   EGBGB, § 312j Abs. 2 and § 312f Abs. 2 BGB) instead of "to be verified".
 * - Snippets of the PDF in German and English for existing shops (INSERT IGNORE keeps changed snippets).
 */
class Migrations_Migration3165 extends AbstractMigration
{
    /**
     * name => locale => value, identical to snippets/frontend/detail/legal_info.ini.
     */
    public const SNIPPETS = [
        'GuaranteeDocumentTitle' => [
            'de_DE' => 'Hinweis auf das gesetzliche Gewährleistungsrecht',
            'en_GB' => 'Notice on the legal guarantee',
        ],
        'GuaranteeDocumentIntro' => [
            'de_DE' => 'Zu Ihrer Bestellung %orderNumber% vom %orderDate%',
            'en_GB' => 'For your order %orderNumber% of %orderDate%',
        ],
        'GuaranteeDocumentNoticeTitle' => [
            'de_DE' => 'Harmonisierte Mitteilung über das gesetzliche Gewährleistungsrecht',
            'en_GB' => 'Harmonised notice on the legal guarantee',
        ],
        'GuaranteeDocumentLabelsTitle' => [
            'de_DE' => 'Haltbarkeitsgarantie des Herstellers',
            'en_GB' => 'Manufacturer’s durability guarantee',
        ],
        'GuaranteeDocumentArticleNumber' => [
            'de_DE' => 'Artikelnummer',
            'en_GB' => 'Item number',
        ],
        'GuaranteeDocumentYears' => [
            'de_DE' => 'Jahre',
            'en_GB' => 'years',
        ],
        'GuaranteeDocumentFilename' => [
            'de_DE' => 'Gewaehrleistungshinweis',
            'en_GB' => 'Legal-guarantee-notice',
        ],
    ];

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
SET @formId = (SELECT id FROM s_core_config_forms WHERE name = 'Nuevo5LegalInfo' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT IGNORE INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
VALUES (@formId, 'nuevo5GuaranteeNoticeOrderMail', 'b:1;', 'Gewährleistungshinweis und Garantie-Labels als PDF zur Bestellbestätigung', 'Hängt der Bestellbestätigung (Mailvorlage sORDER) eine PDF-Datei mit der Mitteilung und den Garantie-Labels der bestellten Artikel an. Wirkt nur, wenn „Hinweis auf gesetzliche Gewährleistung anzeigen“ oder „Garantie-Label für Haltbarkeitsgarantien anzeigen“ eingeschaltet ist. Die Bestätigung eines Fernabsatzvertrags auf einem dauerhaften Datenträger muss die Angaben nach Art. 246a EGBGB enthalten, soweit sie nicht schon vor Vertragsschluss auf einem dauerhaften Datenträger bereitgestellt wurden (§ 312f Abs. 2 BGB). Keine Rechtsberatung.', 'boolean', 0, 4, 1, NULL)
SQL);
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT id FROM s_core_config_elements WHERE form_id = @formId AND name = 'nuevo5GuaranteeNoticeOrderMail' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT IGNORE INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
VALUES (@elementId, 2, 'Guarantee notice and labels as PDF with the order confirmation', 'Attaches a PDF with the notice and the guarantee labels of the ordered items to the order confirmation (mail template sORDER). Has an effect only if the guarantee notice or the guarantee labels are shown. Not legal advice.')
SQL);

        $this->addSql(<<<'SQL'
UPDATE `s_core_config_elements` SET `description` = 'Zeigt die harmonisierte Mitteilung über das gesetzliche Gewährleistungsrecht (Anhang I der Durchführungsverordnung (EU) 2025/1960) auf der Produktseite und auf der letzten Bestellseite an. In Deutschland Art. 246a § 1 Abs. 1 Satz 1 Nr. 11 EGBGB (seit 27.09.2026). Nicht anzuwenden auf die in § 312 Abs. 2 BGB genannten Verträge. Keine Rechtsberatung.'
WHERE `name` = 'nuevo5GuaranteeNoticeActive'
SQL);
        $this->addSql(<<<'SQL'
UPDATE `s_core_config_elements` SET `description` = 'Zeigt bei Artikeln mit gepflegtem Garantie-Label (Artikelattribut) das Label neben dem Produktbild und auf der letzten Bestellseite an. Pflicht bei einer gewerblichen Haltbarkeitsgarantie des Herstellers ohne zusätzliche Kosten für die gesamte Ware mit einer Dauer von mehr als zwei Jahren (Art. 246a § 1 Abs. 1 Satz 1 Nr. 11a EGBGB; unmittelbar vor der Bestellung nach § 312j Abs. 2 BGB). Keine Rechtsberatung.'
WHERE `name` = 'nuevo5GuaranteeLabelActive'
SQL);

        foreach (self::SNIPPETS as $name => $values) {
            foreach ($values as $locale => $value) {
                $this->addSql(sprintf(
                    'INSERT IGNORE INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)'
                    . ' SELECT %s, 1, id, %s, %s, NOW(), NOW(), 0 FROM s_core_locales WHERE locale = %s',
                    $this->connection->quote('frontend/detail/legal_info'),
                    $this->connection->quote($name),
                    $this->connection->quote($value),
                    $this->connection->quote($locale)
                ));
            }
        }
    }
}
