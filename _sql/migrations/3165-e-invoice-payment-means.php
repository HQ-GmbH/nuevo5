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
 * E-invoice, payment means (Roadmap R3, Nuevo5\Components\EInvoice\PaymentMeansResolver), adds to the form
 * "E-Rechnung" of migration 3090:
 * - "Zahlungsarten (BT-81)": payment means type code (UNTDID 4461) by technical name of the payment method, one per
 *   line; default for the payment methods of the core (prepayment and invoice: SEPA credit transfer 58, sepa and
 *   debit: SEPA direct debit 59, cash on delivery: in cash 10). Payment methods not listed get 58 as before.
 * - "Gläubiger-Identifikationsnummer" for SEPA direct debit (BT-90); empty: the setting "sepaSellerId" of the SEPA
 *   configuration of the core.
 * The e-invoice itself stays disabled by default (migration 3090).
 */
class Migrations_Migration3165 extends AbstractMigration
{
    public const DEFAULT_PAYMENT_MEANS = "prepayment=58\ninvoice=58\nsepa=59\ndebit=59\ncash=10";

    // name, type, default value, position, German label, German description, English label, English description
    private const ELEMENTS = [
        ['nuevo5EInvoicePaymentMeans', 'textarea', self::DEFAULT_PAYMENT_MEANS, 162, 'Zahlungsarten (BT-81)',
            'Code der Zahlungsart in der E-Rechnung (UNTDID 4461) je Zahlungsart, eine Zeile je Zahlungsart im Format „Name=Code“ (Name der Zahlungsart wie im Feld „Name“ unter Einstellungen > Zahlungsarten, z. B. „sepa=59“). Möglich: 58 SEPA-Überweisung, 30 Überweisung (nicht SEPA), 59 SEPA-Lastschrift (mit Mandatsreferenz = Bestellnummer, Gläubiger-ID und IBAN des Kunden aus den Zahlungsdaten der Bestellung), 10 Barzahlung (z. B. Nachnahme), 68 Online-Zahlungsdienst (z. B. PayPal), ZZZ sonstige vereinbarte Zahlungsart. Nicht aufgeführte Zahlungsarten: 58 auf die IBAN oben. Kartenzahlungen (48, 54, 55) werden nicht unterstützt. Gutschriften und Stornorechnungen erhalten statt 59 immer 58.',
            'Payment methods (BT-81)',
            'Payment means code in the e-invoice (UNTDID 4461) per payment method, one line per payment method as "name=code" (name of the payment method as in the field "Name" of the payment methods, e.g. "sepa=59"). Possible: 58 SEPA credit transfer, 30 credit transfer (not SEPA), 59 SEPA direct debit (mandate reference = order number, creditor identifier and IBAN of the customer from the payment data of the order), 10 in cash (e.g. cash on delivery), 68 online payment service (e.g. PayPal), ZZZ mutually defined. Payment methods not listed: 58 to the IBAN above. Card payments (48, 54, 55) are not supported. Credit notes and cancellation invoices always get 58 instead of 59.'],
        ['nuevo5EInvoiceCreditorId', 'text', '', 164, 'Gläubiger-Identifikationsnummer',
            'Für SEPA-Lastschrift (BT-90). Leer: Gläubiger-Identifikationsnummer der SEPA-Konfiguration (Grundeinstellungen > Storefront > SEPA-Konfiguration).',
            'Creditor identifier',
            'For SEPA direct debit (BT-90). Empty: creditor identifier of the SEPA configuration.'],
    ];

    public function up($modus)
    {
        $this->addSql("SET @formId = (SELECT id FROM s_core_config_forms WHERE `name` = 'Nuevo5EInvoice' LIMIT 1)");

        foreach (self::ELEMENTS as [$name, $type, $value, $position, $label, $description, $labelEn, $descriptionEn]) {
            $this->addSql(sprintf(
                'INSERT IGNORE INTO s_core_config_elements (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
                 VALUES (@formId, %s, %s, %s, %s, %s, 0, %d, 1, NULL)',
                $this->connection->quote($name),
                $this->connection->quote(serialize($value)),
                $this->connection->quote($label),
                $this->connection->quote($description),
                $this->connection->quote($type),
                $position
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

        // The IBAN is no longer needed for every payment method
        $this->addSql(sprintf(
            "UPDATE s_core_config_elements SET description = %s WHERE form_id = @formId AND name = 'nuevo5EInvoiceIban'",
            $this->connection->quote('Konto für die Zahlung per Überweisung (BT-84, Zahlungsarten mit Code 58 oder 30). Pflicht für XRechnung, wenn die Zahlungsart der Bestellung eine Überweisung ist.')
        ));
    }
}
