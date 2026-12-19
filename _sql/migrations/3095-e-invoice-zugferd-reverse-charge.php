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
 * E-invoice, second step (Roadmap R3, Nuevo5\Components\EInvoice), adds to the form "E-Rechnung" of migration 3090:
 * - "E-Rechnung als ZUGFeRD-PDF": embeds the XML (profile EN 16931) into the PDF of the document (PDF/A-3), enabled
 *   by default; it only has an effect while the e-invoice itself is enabled (disabled by default)
 * - reverse charge (category AE, section 13b UStG), disabled by default: per tax and for tax-free orders, with the
 *   text required by section 14a (5) UStG as default exemption reason
 * - column s_nuevo5_e_invoice.pdf: "zugferd" if the XML was embedded into the PDF, "failed" if that failed
 * - number range "doc_3" (Stornorechnungen, starting after 40000): while the e-invoice is enabled, cancellation
 *   invoices get a number of their own (BT-1); snippet "DocumentIndexCancelationOwnNumber" shows it on the PDF
 * Cancellation invoices (Stornorechnung) now also get an e-invoice; the description of "E-Rechnung erstellen" says so.
 */
class Migrations_Migration3095 extends AbstractMigration
{
    /**
     * Snippets of the cancellation invoice, identical to snippets/documents/index_sr.ini
     */
    public const SNIPPETS = [
        'DocumentIndexCancelationOwnNumber' => [
            'de_DE' => 'Stornorechnung Nr. {$Document.id}',
            'en_GB' => 'Reversal invoice No. {$Document.id}',
        ],
    ];

    // name, type, default value, German label, German description, English label, English description, options
    private const ELEMENTS = [
        ['nuevo5EInvoiceZugferdPdf', 'boolean', true, 'E-Rechnung als ZUGFeRD-PDF',
            'Bettet die E-Rechnung in die PDF des Belegs ein (ZUGFeRD/Factur-X, Profil EN 16931, PDF/A-3). Die XML wird dann im Profil EN 16931 erstellt und nicht mehr separat an die Belegmail angehängt. Kunden mit Leitweg-ID erhalten weiterhin eine XRechnung als reine XML. Aus: PDF wie bisher, E-Rechnung als separate XML.',
            'E-invoice as ZUGFeRD PDF',
            'Embeds the e-invoice into the PDF of the document (ZUGFeRD/Factur-X, profile EN 16931, PDF/A-3). The XML is then created in the profile EN 16931 and no longer attached separately to the document mail. Customers with a Leitweg-ID still get an XRechnung as pure XML. Off: PDF as before, e-invoice as separate XML.'],
        ['nuevo5EInvoiceReverseChargeTaxIds', 'select', [], 'Reverse Charge: Steuersätze',
            'Positionen mit diesen Steuersätzen erscheinen in der E-Rechnung als Steuerschuldnerschaft des Leistungsempfängers (Kategorie AE, § 13b UStG). Der Steuersatz muss 0 % sein. Leer: kein Reverse Charge. Bitte mit der Steuerberatung abstimmen.',
            'Reverse charge: taxes',
            'Positions with these taxes appear in the e-invoice as reverse charge (category AE, section 13b UStG). The tax rate must be 0 %. Empty: no reverse charge.',
            ['store' => 'base.Tax', 'displayField' => 'name', 'valueField' => 'id', 'multiSelect' => true]],
        ['nuevo5EInvoiceReverseChargeTaxFree', 'select', 'off', 'Reverse Charge für steuerfreie Bestellungen',
            'Steuerfreie Bestellungen als Steuerschuldnerschaft des Leistungsempfängers (Kategorie AE) statt steuerfrei im Inland (E) bzw. innergemeinschaftliche Lieferung (K). Standard: aus. Bitte mit der Steuerberatung abstimmen.',
            'Reverse charge for tax-free orders',
            'Tax-free orders as reverse charge (category AE) instead of exempt in the country of the seller (E) or intra-community supply (K). Default: off.',
            ['store' => [
                ['off', 'Aus'],
                ['domestic', 'Im Land des Verkäufers (statt E)'],
                ['eu', 'In andere EU-Länder (statt K)'],
                ['all', 'Im Land des Verkäufers und in andere EU-Länder'],
            ]]],
        ['nuevo5EInvoiceReasonReverseCharge', 'text', 'Steuerschuldnerschaft des Leistungsempfängers', 'Befreiungsgrund Reverse Charge',
            'Text für Kategorie AE (BT-120). Die Angabe „Steuerschuldnerschaft des Leistungsempfängers“ verlangt § 14a Abs. 1 und 5 UStG.',
            'Exemption reason reverse charge', 'Text for category AE (BT-120).'],
    ];

    public function up($modus)
    {
        $exists = (int) $this->connection->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_e_invoice' AND COLUMN_NAME = 'pdf'"
        )->fetchColumn();
        if ($exists === 0) {
            $this->addSql("ALTER TABLE `s_nuevo5_e_invoice` ADD `pdf` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' AFTER `messages`");
        }

        $this->addSql("SET @formId = (SELECT id FROM s_core_config_forms WHERE `name` = 'Nuevo5EInvoice' LIMIT 1)");

        foreach (self::ELEMENTS as $index => $element) {
            [$name, $type, $value, $label, $description, $labelEn, $descriptionEn] = $element;
            $options = isset($element[7]) ? serialize($element[7]) : null;

            // After the 21 elements of migration 3090 (positions 0 to 200)
            $this->addSql(sprintf(
                'INSERT IGNORE INTO s_core_config_elements (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
                 VALUES (@formId, %s, %s, %s, %s, %s, 0, %d, 1, %s)',
                $this->connection->quote($name),
                $this->connection->quote(serialize($value)),
                $this->connection->quote($label),
                $this->connection->quote($description),
                $this->connection->quote($type),
                210 + $index * 10,
                $options === null ? 'NULL' : $this->connection->quote($options)
            ));
            $this->addSql(sprintf(
                'INSERT INTO s_core_config_element_translations (`element_id`, `locale_id`, `label`, `description`)
                 SELECT e.id, l.id, %s, %s FROM s_core_config_elements e, s_core_locales l
                 WHERE e.form_id = @formId AND e.name = %s AND l.locale = \'en_GB\'
                 AND NOT EXISTS (SELECT 1 FROM s_core_config_element_translations t WHERE t.element_id = e.id AND t.locale_id = l.id)',
                $this->connection->quote($labelEn),
                $this->connection->quote($descriptionEn),
                $this->connection->quote($name)
            ));
        }

        $this->addSql("INSERT IGNORE INTO s_order_number (`number`, `name`, `desc`) VALUES (40000, 'doc_3', 'Stornorechnungen')");
        foreach (self::SNIPPETS as $name => $values) {
            foreach ($values as $locale => $value) {
                $this->addSql(sprintf(
                    'INSERT IGNORE INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)'
                    . ' SELECT %s, 1, id, %s, %s, NOW(), NOW(), 0 FROM s_core_locales WHERE locale = %s',
                    $this->connection->quote('documents/index_sr'),
                    $this->connection->quote($name),
                    $this->connection->quote($value),
                    $this->connection->quote($locale)
                ));
            }
        }

        $this->addSql(sprintf(
            "UPDATE s_core_config_elements SET description = %s WHERE form_id = @formId AND name = 'nuevo5EInvoiceActive'",
            $this->connection->quote('Erstellt zu jeder Rechnung, Gutschrift und Stornorechnung zusätzlich eine E-Rechnung (XML nach EN 16931), die im Backend bei den Belegen der Bestellung heruntergeladen werden kann und je nach Einstellung in die PDF eingebettet (ZUGFeRD) oder an die Belegmail angehängt wird. Pflicht im Inland zwischen Unternehmern nach § 14 UStG (Übergangsregeln in § 27 Abs. 38 UStG).')
        ));
        $this->addSql(sprintf(
            "UPDATE s_core_config_element_translations t
             JOIN s_core_config_elements e ON e.id = t.element_id AND e.form_id = @formId AND e.name = 'nuevo5EInvoiceActive'
             JOIN s_core_locales l ON l.id = t.locale_id AND l.locale = 'en_GB'
             SET t.description = %s",
            $this->connection->quote('Creates an e-invoice (XML according to EN 16931) for every invoice, credit note and cancellation invoice. It can be downloaded with the documents of the order in the backend and, depending on the settings, is embedded into the PDF (ZUGFeRD) or attached to the document mail.')
        ));
    }
}
