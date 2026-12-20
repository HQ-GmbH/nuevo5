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
 * E-invoice, payment means (Roadmap R3, Nuevo5\Components\EInvoice\PaymentMeansResolver):
 * - free text field of the payment methods (s_core_paymentmeans_attributes.nuevo5_e_invoice_payment_means, selection
 *   list) with the payment means type code (BT-81, UNTDID 4461) of the e-invoice; shown in Settings > Payment methods,
 *   tab of the free text fields. Empty: default of the payment method, otherwise 58 as before. Defaults for the
 *   payment methods of the core (PaymentMeansResolver::DEFAULT_CODES, also used for an empty field), existing values
 *   are kept: prepayment and invoice 58, sepa and debit 59 (SEPA direct debit), cash 10.
 * - setting "Gläubiger-Identifikationsnummer" in the form "E-Rechnung" of migration 3090 for SEPA direct debit
 *   (BT-90); empty: the setting "sepaSellerId" of the SEPA configuration of the core.
 * The e-invoice itself stays disabled by default (migration 3090).
 */
class Migrations_Migration3165 extends AbstractMigration
{
    public const COLUMN = 'nuevo5_e_invoice_payment_means';

    /**
     * Values of the selection list (key = code); identical to PaymentMeans::SUPPORTED
     */
    public const CODES = [
        '58' => '58 – SEPA-Überweisung',
        '30' => '30 – Überweisung (nicht SEPA)',
        '59' => '59 – SEPA-Lastschrift (Mandat, Gläubiger-ID, IBAN des Kunden)',
        '10' => '10 – Barzahlung (z. B. Nachnahme)',
        '68' => '68 – Online-Zahlungsdienst (z. B. PayPal)',
        'ZZZ' => 'ZZZ – Sonstige vereinbarte Zahlungsart',
    ];

    /**
     * Defaults for the payment methods of the core; identical to PaymentMeansResolver::DEFAULT_CODES (checked by the
     * test). Kept as literals: the updater runs migrations without the autoloader of the shop.
     */
    public const DEFAULTS = [
        'prepayment' => '58',
        'invoice' => '58',
        'sepa' => '59',
        'debit' => '59',
        'cash' => '10',
    ];

    public function up($modus)
    {
        $exists = (int) $this->connection->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_core_paymentmeans_attributes' AND COLUMN_NAME = '" . self::COLUMN . "'"
        )->fetchColumn();
        if ($exists === 0) {
            // Column type of free text fields of the type "combobox" (AttributeBundle TypeMapping)
            $this->addSql('ALTER TABLE `s_core_paymentmeans_attributes` ADD `' . self::COLUMN . '` MEDIUMTEXT NULL DEFAULT NULL');
        }

        $store = [];
        foreach (self::CODES as $code => $label) {
            $store[] = ['key' => (string) $code, 'value' => $label];
        }
        $this->addSql(sprintf(
            'INSERT INTO s_attribute_configuration
                (`table_name`, `column_name`, `column_type`, `default_value`, `position`, `translatable`, `display_in_backend`, `custom`,
                 `help_text`, `support_text`, `label`, `entity`, `array_store`, `readonly`)
             SELECT %s, %s, %s, NULL, 100, 0, 1, 0, %s, %s, %s, NULL, %s, 0 FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM s_attribute_configuration WHERE table_name = %s AND column_name = %s)',
            $this->connection->quote('s_core_paymentmeans_attributes'),
            $this->connection->quote(self::COLUMN),
            $this->connection->quote('combobox'),
            $this->connection->quote('Code der Zahlungsart in der E-Rechnung (BT-81, UNTDID 4461). Leer: Vorgabe der Zahlungsart (Vorkasse und Rechnung 58, SEPA und Lastschrift 59, Nachnahme 10), sonst 58 SEPA-Überweisung auf die IBAN aus den Einstellungen der E-Rechnung. Bei 59 SEPA-Lastschrift: Mandatsreferenz = Bestellnummer, Gläubiger-ID aus den Einstellungen, IBAN des Kunden aus den Zahlungsdaten der Bestellung. Kartenzahlungen werden nicht unterstützt. Gutschriften und Stornorechnungen erhalten statt 59 immer 58.'),
            $this->connection->quote('Nur wirksam, wenn die E-Rechnung eingeschaltet ist.'),
            $this->connection->quote('E-Rechnung: Zahlungsart (BT-81)'),
            $this->connection->quote(json_encode($store, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)),
            $this->connection->quote('s_core_paymentmeans_attributes'),
            $this->connection->quote(self::COLUMN)
        ));

        // Defaults for the payment methods of the core, so they are visible in the backend; values set before are kept.
        // The e-invoice does not depend on these rows: an empty field means the same default (the demo data empty
        // s_core_paymentmeans_attributes after the migrations).
        foreach (self::DEFAULTS as $name => $code) {
            $this->addSql(sprintf(
                'INSERT INTO s_core_paymentmeans_attributes (`paymentmeanID`, `%1$s`)
                 SELECT id, %2$s FROM s_core_paymentmeans WHERE `name` = %3$s
                 ON DUPLICATE KEY UPDATE `%1$s` = IF(`%1$s` IS NULL OR `%1$s` = \'\', VALUES(`%1$s`), `%1$s`)',
                self::COLUMN,
                $this->connection->quote($code),
                $this->connection->quote($name)
            ));
        }

        $this->addSql("SET @formId = (SELECT id FROM s_core_config_forms WHERE `name` = 'Nuevo5EInvoice' LIMIT 1)");
        $this->addSql(sprintf(
            'INSERT IGNORE INTO s_core_config_elements (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
             VALUES (@formId, %s, %s, %s, %s, %s, 0, 164, 1, NULL)',
            $this->connection->quote('nuevo5EInvoiceCreditorId'),
            $this->connection->quote(serialize('')),
            $this->connection->quote('Gläubiger-Identifikationsnummer'),
            $this->connection->quote('Für SEPA-Lastschrift (BT-90). Leer: Gläubiger-Identifikationsnummer der SEPA-Konfiguration (Grundeinstellungen > Storefront > SEPA-Konfiguration). Welche Zahlungsart als Lastschrift gilt, steht im Freitextfeld „E-Rechnung: Zahlungsart (BT-81)“ der Zahlungsart.'),
            $this->connection->quote('text')
        ));
        $this->addSql(sprintf(
            'INSERT INTO s_core_config_element_translations (`element_id`, `locale_id`, `label`, `description`)
             SELECT e.id, l.id, %s, %s FROM s_core_config_elements e, s_core_locales l
             WHERE e.form_id = @formId AND e.name = \'nuevo5EInvoiceCreditorId\' AND l.locale = \'en_GB\'
             AND NOT EXISTS (SELECT 1 FROM s_core_config_element_translations t WHERE t.element_id = e.id AND t.locale_id = l.id)',
            $this->connection->quote('Creditor identifier'),
            $this->connection->quote('For SEPA direct debit (BT-90). Empty: creditor identifier of the SEPA configuration.')
        ));

        // The IBAN is no longer needed for every payment method
        $this->addSql(sprintf(
            "UPDATE s_core_config_elements SET description = %s WHERE form_id = @formId AND name = 'nuevo5EInvoiceIban'",
            $this->connection->quote('Konto für die Zahlung per Überweisung (BT-84; Zahlungsarten mit Code 58 oder 30 im Freitextfeld „E-Rechnung: Zahlungsart (BT-81)“ bzw. dessen Vorgabe). Pflicht für XRechnung, wenn die Zahlungsart der Bestellung eine Überweisung ist.')
        ));
    }
}
