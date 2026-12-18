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
 * E-invoice according to EN 16931 (Roadmap R3, Nuevo5\Components\EInvoice):
 * - settings form "E-Rechnung" under Basic settings > Shop settings, disabled by default
 * - customer attribute "nuevo5_buyer_reference" (Leitweg-ID of public buyers or another buyer reference, BT-10)
 * - table s_nuevo5_e_invoice with the result per document (format or reasons why it could not be created)
 */
class Migrations_Migration3030 extends AbstractMigration
{
    /**
     * name, type, default value, German label, German description, English label, English description, options
     *
     * @var list<array{0: string, 1: string, 2: mixed, 3: string, 4: string, 5: string, 6: string, 7?: array<string, mixed>}>
     */
    private const ELEMENTS = [
        ['nuevo5EInvoiceActive', 'boolean', false, 'E-Rechnung erstellen',
            'Erstellt zu jeder Rechnung und Gutschrift zusätzlich eine E-Rechnung (XML nach EN 16931), die im Backend bei den Belegen der Bestellung heruntergeladen und an die Belegmail angehängt werden kann. Pflicht im Inland zwischen Unternehmern nach § 14 UStG (Übergangsregeln in § 27 Abs. 38 UStG).',
            'Create e-invoices',
            'Creates an e-invoice (XML according to EN 16931) for every invoice and credit note. It can be downloaded with the documents of the order in the backend and is attached to the document mail.'],
        ['nuevo5EInvoiceFormat', 'select', 'xrechnung', 'Format',
            'XRechnung 3.0 erfüllt auch die Vorgaben öffentlicher Auftraggeber. Kunden mit Leitweg-ID (Freitextfeld am Kunden) erhalten immer eine XRechnung.',
            'Format',
            'XRechnung 3.0 also meets the requirements of public buyers. Customers with a Leitweg-ID (attribute of the customer) always get an XRechnung.',
            ['store' => [['xrechnung', 'XRechnung 3.0 (CII)'], ['en16931', 'EN 16931 (CII, wie ZUGFeRD-Profil EN 16931)']]]],
        ['nuevo5EInvoiceCompaniesOnly', 'boolean', true, 'Nur für Firmenkunden',
            'E-Rechnung nur, wenn in der Rechnungsadresse eine Firma steht oder am Kunden eine Leitweg-ID hinterlegt ist. Rechnungen an Verbraucher müssen keine E-Rechnungen sein.',
            'Companies only',
            'E-invoice only if the billing address has a company or the customer has a Leitweg-ID. Invoices to consumers do not need to be e-invoices.'],
        ['nuevo5EInvoiceSellerName', 'text', '', 'Firmenname (Verkäufer)', 'Vollständiger Name des Unternehmens wie auf der Rechnung (BT-27).', 'Company name (seller)', 'Full name of the company as on the invoice (BT-27).'],
        ['nuevo5EInvoiceSellerStreet', 'text', '', 'Straße und Hausnummer', '', 'Street and number', ''],
        ['nuevo5EInvoiceSellerPostcode', 'text', '', 'PLZ', '', 'Postcode', ''],
        ['nuevo5EInvoiceSellerCity', 'text', '', 'Ort', '', 'City', ''],
        ['nuevo5EInvoiceSellerCountry', 'text', 'DE', 'Land (ISO-Code)', 'Zweistelliger Ländercode, z. B. DE.', 'Country (ISO code)', 'Two-letter country code, e.g. DE.'],
        ['nuevo5EInvoiceSellerVatId', 'text', '', 'USt-IdNr.', 'Mit Ländercode, z. B. DE123456789 (BT-31). Pflicht für die E-Rechnung.', 'VAT ID', 'With country code, e.g. DE123456789 (BT-31). Required for the e-invoice.'],
        ['nuevo5EInvoiceSellerTaxNumber', 'text', '', 'Steuernummer', 'Optional, zusätzlich zur USt-IdNr. (BT-32).', 'Tax number', 'Optional, in addition to the VAT ID (BT-32).'],
        ['nuevo5EInvoiceSellerEmail', 'text', '', 'E-Mail-Adresse für E-Rechnungen', 'Elektronische Adresse des Verkäufers (BT-34). Leer: E-Mail des Ansprechpartners.', 'E-mail address for e-invoices', 'Electronic address of the seller (BT-34). Empty: e-mail of the contact.'],
        ['nuevo5EInvoiceContactName', 'text', '', 'Ansprechpartner', 'Name oder Abteilung (BT-41).', 'Contact', 'Name or department (BT-41).'],
        ['nuevo5EInvoiceContactPhone', 'text', '', 'Telefon des Ansprechpartners', '', 'Phone of the contact', ''],
        ['nuevo5EInvoiceContactEmail', 'text', '', 'E-Mail des Ansprechpartners', '', 'E-mail of the contact', ''],
        ['nuevo5EInvoiceIban', 'text', '', 'IBAN', 'Konto für die Zahlung per Überweisung (BT-84). Pflicht für XRechnung.', 'IBAN', 'Account for payment by credit transfer (BT-84). Required for XRechnung.'],
        ['nuevo5EInvoiceBic', 'text', '', 'BIC', '', 'BIC', ''],
        ['nuevo5EInvoiceAccountName', 'text', '', 'Kontoinhaber', 'Leer: Firmenname.', 'Account holder', 'Empty: company name.'],
        ['nuevo5EInvoicePaymentDays', 'number', 14, 'Zahlungsziel in Tagen', 'Fälligkeitsdatum = Rechnungsdatum + Tage (BT-9).', 'Payment term in days', 'Due date = invoice date + days (BT-9).'],
        ['nuevo5EInvoiceReasonIntraCommunity', 'text', 'Steuerfreie innergemeinschaftliche Lieferung', 'Befreiungsgrund innergemeinschaftliche Lieferung',
            'Text für steuerfreie Bestellungen in andere EU-Länder (Kategorie K, BT-120). Bitte mit der Steuerberatung abstimmen.',
            'Exemption reason intra-community supply', 'Text for tax-free orders to other EU countries (category K, BT-120).'],
        ['nuevo5EInvoiceReasonExport', 'text', 'Steuerfreie Ausfuhrlieferung', 'Befreiungsgrund Ausfuhr',
            'Text für steuerfreie Bestellungen in Länder außerhalb der EU (Kategorie G, BT-120). Bitte mit der Steuerberatung abstimmen.',
            'Exemption reason export', 'Text for tax-free orders to countries outside the EU (category G, BT-120).'],
        ['nuevo5EInvoiceReasonExempt', 'text', '', 'Befreiungsgrund steuerfrei (Inland)',
            'Text für steuerfreie Bestellungen im Land des Verkäufers (Kategorie E, BT-120). Leer: dafür wird keine E-Rechnung erstellt.',
            'Exemption reason exempt (domestic)', 'Text for tax-free orders in the country of the seller (category E, BT-120). Empty: no e-invoice for them.'],
    ];

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_e_invoice` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `document_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `invoice_number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `format` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `messages` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_id` (`document_id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
INSERT IGNORE INTO s_core_config_forms (`parent_id`, `name`, `label`, `description`, `position`, `plugin_id`)
VALUES ((SELECT id FROM (SELECT id FROM s_core_config_forms WHERE `name` = 'Base' LIMIT 1) AS base), 'Nuevo5EInvoice', 'E-Rechnung', NULL, 95, NULL)
SQL);
        $this->addSql("SET @formId = (SELECT id FROM s_core_config_forms WHERE `name` = 'Nuevo5EInvoice' LIMIT 1)");
        $this->addSql(
            "INSERT INTO s_core_config_form_translations (`form_id`, `locale_id`, `label`, `description`)
             SELECT @formId, id, 'E-invoice', NULL FROM s_core_locales WHERE locale = 'en_GB'
             AND NOT EXISTS (SELECT 1 FROM s_core_config_form_translations t WHERE t.form_id = @formId AND t.locale_id = s_core_locales.id)"
        );

        foreach (self::ELEMENTS as $position => $element) {
            [$name, $type, $value, $label, $description, $labelEn, $descriptionEn] = $element;
            $options = isset($element[7]) ? serialize($element[7]) : null;

            $this->addSql(sprintf(
                'INSERT IGNORE INTO s_core_config_elements (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
                 VALUES (@formId, %s, %s, %s, %s, %s, 0, %d, 1, %s)',
                $this->connection->quote($name),
                $this->connection->quote(serialize($value)),
                $this->connection->quote($label),
                $description === '' ? 'NULL' : $this->connection->quote($description),
                $this->connection->quote($type),
                $position * 10,
                $options === null ? 'NULL' : $this->connection->quote($options)
            ));
            $this->addSql(sprintf(
                'INSERT INTO s_core_config_element_translations (`element_id`, `locale_id`, `label`, `description`)
                 SELECT e.id, l.id, %s, %s FROM s_core_config_elements e, s_core_locales l
                 WHERE e.form_id = @formId AND e.name = %s AND l.locale = \'en_GB\'
                 AND NOT EXISTS (SELECT 1 FROM s_core_config_element_translations t WHERE t.element_id = e.id AND t.locale_id = l.id)',
                $this->connection->quote($labelEn),
                $descriptionEn === '' ? 'NULL' : $this->connection->quote($descriptionEn),
                $this->connection->quote($name)
            ));
        }

        $exists = (int) $this->connection->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_user_attributes' AND COLUMN_NAME = 'nuevo5_buyer_reference'"
        )->fetchColumn();
        if ($exists === 0) {
            $this->addSql('ALTER TABLE `s_user_attributes` ADD `nuevo5_buyer_reference` VARCHAR(255) NULL DEFAULT NULL');
        }
        $this->addSql(<<<'SQL'
INSERT IGNORE INTO s_attribute_configuration
    (`table_name`, `column_name`, `column_type`, `default_value`, `position`, `translatable`, `display_in_backend`, `custom`,
     `help_text`, `support_text`, `label`, `entity`, `array_store`, `readonly`)
VALUES ('s_user_attributes', 'nuevo5_buyer_reference', 'string', NULL, 100, 0, 1, 0,
    'Für E-Rechnungen (BT-10): Leitweg-ID öffentlicher Auftraggeber (z. B. 991-12345-67) oder eine andere Referenz, die der Kunde auf Rechnungen verlangt. Mit Leitweg-ID wird immer eine XRechnung erstellt.',
    '', 'Leitweg-ID / Käuferreferenz (E-Rechnung)', NULL, NULL, 0)
SQL);
    }
}
