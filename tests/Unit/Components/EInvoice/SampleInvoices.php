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

namespace Shopware\Tests\Unit\Components\EInvoice;

use DateTimeImmutable;
use Nuevo5\Components\EInvoice\DocumentAllowance;
use Nuevo5\Components\EInvoice\Invoice;
use Nuevo5\Components\EInvoice\InvoiceLine;
use Nuevo5\Components\EInvoice\Party;
use Nuevo5\Components\EInvoice\PaymentMeans;
use Nuevo5\Components\EInvoice\TaxCategory;

/**
 * Sample invoices (fictitious data) for the unit tests and for the validation with the KoSIT validator in the CI
 * (.github/scripts/e-invoice-samples.php, .github/scripts/check-e-invoices.sh).
 */
final class SampleInvoices
{
    /**
     * Valid example IBAN (check digits correct), not a real account
     */
    public const IBAN = 'DE89370400440532013000';

    /**
     * Valid example IBAN of the buyer for SEPA direct debit (check digits correct), not a real account
     */
    public const DEBTOR_IBAN = 'DE02120300000000202051';

    /**
     * SEPA creditor identifier in the format of the Deutsche Bundesbank (check digits correct), not a real creditor
     */
    public const CREDITOR_ID = 'DE98ZZZ09999999999';

    /**
     * @return array<string, Invoice>
     */
    public static function all(): array
    {
        return [
            'domestic-xrechnung' => self::domestic(Invoice::FORMAT_XRECHNUNG),
            'domestic-en16931' => self::domestic(Invoice::FORMAT_EN16931),
            'public-buyer-leitweg-id' => self::publicBuyer(),
            'intra-community' => self::taxFree(TaxCategory::INTRA_COMMUNITY, 'AT', 'ATU12345678'),
            'export' => self::taxFree(TaxCategory::EXPORT, 'CH', ''),
            'credit-note' => self::creditNote(),
            'cancellation' => self::cancellation(),
            'reverse-charge' => self::reverseCharge(Invoice::FORMAT_XRECHNUNG),
            'reverse-charge-en16931' => self::reverseCharge(Invoice::FORMAT_EN16931),
            'foreign-currency' => self::foreignCurrency(Invoice::FORMAT_XRECHNUNG),
            'foreign-currency-en16931' => self::foreignCurrency(Invoice::FORMAT_EN16931),
            'paid' => self::paid(),
            'stored-tax' => self::storedTax(),
            'tax-per-piece' => self::taxPerPiece(),
            // Payment means (BT-81): SEPA credit transfer (58) is in all samples above
            'credit-transfer-30' => self::domestic(Invoice::FORMAT_XRECHNUNG, new PaymentMeans(PaymentMeans::CREDIT_TRANSFER, 'Überweisung'), '20010'),
            'direct-debit' => self::domestic(Invoice::FORMAT_XRECHNUNG, self::directDebit(), '20011'),
            'direct-debit-en16931' => self::domestic(Invoice::FORMAT_EN16931, self::directDebit(), '20012'),
            'cash' => self::domestic(Invoice::FORMAT_XRECHNUNG, new PaymentMeans(PaymentMeans::IN_CASH, 'Nachnahme'), '20013'),
            'online-payment' => self::domestic(Invoice::FORMAT_XRECHNUNG, new PaymentMeans(PaymentMeans::ONLINE_PAYMENT_SERVICE, 'PayPal'), '20014'),
            'online-payment-en16931' => self::domestic(Invoice::FORMAT_EN16931, new PaymentMeans(PaymentMeans::ONLINE_PAYMENT_SERVICE, 'PayPal'), '20015'),
            'mutually-defined' => self::domestic(Invoice::FORMAT_XRECHNUNG, new PaymentMeans(PaymentMeans::MUTUALLY_DEFINED, 'Zahlung nach Vereinbarung'), '20016'),
        ];
    }

    public static function seller(): Party
    {
        return new Party(
            name: 'Beispiel Handel GmbH',
            street: 'Musterstraße 1',
            postcode: '10115',
            city: 'Berlin',
            countryCode: 'DE',
            vatId: 'DE123456789',
            taxNumber: '30/123/45678',
            email: 'rechnung@example.com',
            contactName: 'Buchhaltung',
            phone: '+49 30 1234567',
            contactEmail: 'buchhaltung@example.com',
        );
    }

    public static function buyer(string $country = 'DE', string $vatId = 'DE987654321'): Party
    {
        return new Party(
            name: 'Kunde & Söhne KG',
            street: 'Hauptweg 5',
            postcode: $country === 'CH' ? '8001' : '50667',
            city: $country === 'CH' ? 'Zürich' : 'Köln',
            countryCode: $country,
            vatId: $vatId,
            email: 'einkauf@example.org',
            contactName: 'Erika Mustermann',
            id: '20001',
        );
    }

    /**
     * SEPA direct debit (59) with mandate reference (BT-89), creditor identifier (BT-90) and debited account (BT-91)
     */
    public static function directDebit(): PaymentMeans
    {
        return new PaymentMeans(PaymentMeans::SEPA_DIRECT_DEBIT, 'SEPA-Lastschrift', '20011', self::CREDITOR_ID, self::DEBTOR_IBAN);
    }

    public static function domestic(string $format, ?PaymentMeans $paymentMeans = null, string $number = '20001'): Invoice
    {
        // Gross shop: 2 x 11.90 (19 %), 1 x 5.35 (7 %), shipping 4.90 (19 %), voucher -5.00 (19 %)
        // Net per line as the shop rounds it: 20.00, 5.00, 4.12, voucher 4.20
        return new Invoice(
            format: $format,
            typeCode: Invoice::TYPE_INVOICE,
            number: $number,
            issueDate: new DateTimeImmutable('2027-01-15'),
            currency: 'EUR',
            seller: self::seller(),
            buyer: self::buyer(),
            lines: [
                new InvoiceLine('Kaffeebecher „Classic“', 2.0, 10.0, 2000, TaxCategory::STANDARD, 19.0, 'SW10001'),
                new InvoiceLine('Fachbuch E-Rechnung', 1.0, 5.0, 500, TaxCategory::STANDARD, 7.0, 'SW10002'),
                new InvoiceLine('Versandkosten', 1.0, 4.1176, 412, TaxCategory::STANDARD, 19.0),
            ],
            allowances: [new DocumentAllowance('Gutschein NEUKUNDE', 420, TaxCategory::STANDARD, 19.0)],
            dueDate: new DateTimeImmutable('2027-01-29'),
            deliveryDate: new DateTimeImmutable('2027-01-14'),
            buyerReference: '20001',
            orderReference: '20001',
            deliverTo: new Party('Kunde & Söhne KG', 'Lagerstraße 9', '50668', 'Köln', 'DE'),
            iban: self::IBAN,
            bic: 'COBADEFFXXX',
            accountName: 'Beispiel Handel GmbH',
            paymentReference: $number,
            // 23.80 + 5.35 + 4.90 - 5.00 = 29.05 as the shop shows it
            expectedPayableCents: 2905,
            paymentMeans: $paymentMeans ?? new PaymentMeans(),
        );
    }

    /**
     * Three positions of 0.99 gross with the tax of the document: 3 x 0.16 = 0.48, by rate it would be 0.47.
     */
    public static function storedTax(): Invoice
    {
        $line = new InvoiceLine('Aufkleber', 1.0, 0.8319, 83, TaxCategory::STANDARD, 19.0, taxCents: 16);

        return new Invoice(
            format: Invoice::FORMAT_XRECHNUNG,
            typeCode: Invoice::TYPE_INVOICE,
            number: '20017',
            issueDate: new DateTimeImmutable('2027-01-15'),
            currency: 'EUR',
            seller: self::seller(),
            buyer: self::buyer(),
            lines: [$line, $line, $line],
            dueDate: new DateTimeImmutable('2027-01-29'),
            deliveryDate: new DateTimeImmutable('2027-01-14'),
            buyerReference: '20017',
            orderReference: '20017',
            iban: self::IBAN,
            paymentReference: '20017',
            expectedPayableCents: 297,
        );
    }

    /**
     * Net prices, tax rounded per piece as in the cart: 12.39 + 19 % = 14.74, x 6 = 88.44, with shipping 92.97. The tax of
     * the net sum would give 93.00.
     */
    public static function taxPerPiece(): Invoice
    {
        return new Invoice(
            format: Invoice::FORMAT_XRECHNUNG,
            typeCode: Invoice::TYPE_INVOICE,
            number: '20018',
            issueDate: new DateTimeImmutable('2027-01-15'),
            currency: 'EUR',
            seller: self::seller(),
            buyer: self::buyer(),
            lines: [
                new InvoiceLine('Kugelschreiber', 6.0, 12.39, 7434, TaxCategory::STANDARD, 19.0, taxCents: 1410),
                new InvoiceLine('Versandkosten', 1.0, 3.81, 381, TaxCategory::STANDARD, 19.0, taxCents: 72),
            ],
            dueDate: new DateTimeImmutable('2027-01-29'),
            deliveryDate: new DateTimeImmutable('2027-01-14'),
            buyerReference: '20018',
            orderReference: '20018',
            iban: self::IBAN,
            paymentReference: '20018',
            expectedPayableCents: 9297,
        );
    }

    public static function publicBuyer(): Invoice
    {
        return new Invoice(
            format: Invoice::FORMAT_XRECHNUNG,
            typeCode: Invoice::TYPE_INVOICE,
            number: '20002',
            issueDate: new DateTimeImmutable('2027-02-01'),
            currency: 'EUR',
            seller: self::seller(),
            buyer: new Party(
                name: 'Stadt Beispielhausen',
                street: 'Rathausplatz 1',
                postcode: '12345',
                city: 'Beispielhausen',
                countryCode: 'DE',
                email: 'rechnungseingang@example.org',
                id: '20002',
                addressLine2: 'Amt für Schulen',
            ),
            lines: [new InvoiceLine('Druckerpapier A4, 500 Blatt', 10.0, 4.2017, 4202, TaxCategory::STANDARD, 19.0, 'SW20001')],
            dueDate: new DateTimeImmutable('2027-02-15'),
            deliveryDate: new DateTimeImmutable('2027-02-01'),
            buyerReference: '04011000-12345-34',
            orderReference: '20002',
            iban: self::IBAN,
            paymentReference: '20002',
            expectedPayableCents: 5000,
        );
    }

    public static function taxFree(string $category, string $country, string $buyerVatId): Invoice
    {
        return new Invoice(
            format: Invoice::FORMAT_XRECHNUNG,
            typeCode: Invoice::TYPE_INVOICE,
            number: $category === TaxCategory::EXPORT ? '20004' : '20003',
            issueDate: new DateTimeImmutable('2027-03-01'),
            currency: 'EUR',
            seller: self::seller(),
            buyer: self::buyer($country, $buyerVatId),
            lines: [
                new InvoiceLine('Werkzeugkoffer', 3.0, 49.9, 14970, $category, 0.0, 'SW30001'),
                new InvoiceLine('Versandkosten', 1.0, 15.0, 1500, $category, 0.0),
            ],
            exemptionReasons: [$category => $category === TaxCategory::EXPORT
                ? 'Steuerfreie Ausfuhrlieferung'
                : 'Steuerfreie innergemeinschaftliche Lieferung'],
            dueDate: new DateTimeImmutable('2027-03-15'),
            deliveryDate: new DateTimeImmutable('2027-02-27'),
            buyerReference: '20003',
            orderReference: '20003',
            deliverTo: new Party('Kunde & Söhne KG', 'Hauptweg 5', $country === 'CH' ? '8001' : '1010', $country === 'CH' ? 'Zürich' : 'Wien', $country),
            iban: self::IBAN,
            paymentReference: '20003',
            expectedPayableCents: 16470,
        );
    }

    public static function creditNote(): Invoice
    {
        return new Invoice(
            format: Invoice::FORMAT_XRECHNUNG,
            typeCode: Invoice::TYPE_CREDIT_NOTE,
            number: '30001',
            issueDate: new DateTimeImmutable('2027-01-20'),
            currency: 'EUR',
            seller: self::seller(),
            buyer: self::buyer(),
            lines: [new InvoiceLine('Kaffeebecher „Classic“ (Rücksendung)', 1.0, 10.0, 1000, TaxCategory::STANDARD, 19.0, 'SW10001')],
            dueDate: new DateTimeImmutable('2027-02-03'),
            deliveryDate: new DateTimeImmutable('2027-01-14'),
            buyerReference: '20001',
            orderReference: '20001',
            precedingInvoiceNumber: '20001',
            precedingInvoiceDate: new DateTimeImmutable('2027-01-15'),
            iban: self::IBAN,
            expectedPayableCents: 1190,
        );
    }

    /**
     * Cancellation invoice (Stornorechnung) of invoice 20001: credit note (381) with positive amounts and reference
     * to the cancelled invoice (BT-25, BT-26)
     */
    public static function cancellation(): Invoice
    {
        $invoice = self::domestic(Invoice::FORMAT_XRECHNUNG);

        return new Invoice(
            format: Invoice::FORMAT_XRECHNUNG,
            typeCode: Invoice::TYPE_CREDIT_NOTE,
            number: '40001',
            issueDate: new DateTimeImmutable('2027-01-22'),
            currency: 'EUR',
            seller: self::seller(),
            buyer: self::buyer(),
            lines: $invoice->lines,
            allowances: $invoice->allowances,
            dueDate: new DateTimeImmutable('2027-02-05'),
            deliveryDate: new DateTimeImmutable('2027-01-14'),
            buyerReference: '20001',
            orderReference: '20001',
            precedingInvoiceNumber: '20001',
            precedingInvoiceDate: new DateTimeImmutable('2027-01-15'),
            iban: self::IBAN,
            expectedPayableCents: 2905,
            cancellation: true,
        );
    }

    /**
     * Domestic order with a position under reverse charge (section 13b UStG, category AE, rate 0 %) and a taxed
     * position (S, 19 %)
     */
    public static function reverseCharge(string $format): Invoice
    {
        return new Invoice(
            format: $format,
            typeCode: Invoice::TYPE_INVOICE,
            number: $format === Invoice::FORMAT_XRECHNUNG ? '20005' : '20006',
            issueDate: new DateTimeImmutable('2027-04-01'),
            currency: 'EUR',
            seller: self::seller(),
            buyer: self::buyer(),
            lines: [
                new InvoiceLine('Smartphone Modell X', 20.0, 450.0, 900000, TaxCategory::REVERSE_CHARGE, 0.0, 'SW50001'),
                new InvoiceLine('Versandkosten', 1.0, 20.0, 2000, TaxCategory::STANDARD, 19.0),
            ],
            exemptionReasons: [TaxCategory::REVERSE_CHARGE => 'Steuerschuldnerschaft des Leistungsempfängers'],
            dueDate: new DateTimeImmutable('2027-04-15'),
            deliveryDate: new DateTimeImmutable('2027-03-31'),
            buyerReference: '20005',
            orderReference: '20005',
            iban: self::IBAN,
            paymentReference: '20005',
            // 9000.00 + 20.00 + 3.80
            expectedPayableCents: 902380,
        );
    }

    /**
     * Order in US dollars: VAT total also in euro (BT-6, BT-111) with the currency factor of the order
     * (1 EUR = 1.0825 USD; 19.00 USD / 1.0825 = 17.55 EUR)
     */
    public static function foreignCurrency(string $format): Invoice
    {
        return new Invoice(
            format: $format,
            typeCode: Invoice::TYPE_INVOICE,
            number: $format === Invoice::FORMAT_XRECHNUNG ? '20007' : '20008',
            issueDate: new DateTimeImmutable('2027-05-03'),
            currency: 'USD',
            seller: self::seller(),
            buyer: self::buyer(),
            lines: [new InvoiceLine('Werkzeugkoffer', 2.0, 50.0, 10000, TaxCategory::STANDARD, 19.0, 'SW30001')],
            dueDate: new DateTimeImmutable('2027-05-17'),
            deliveryDate: new DateTimeImmutable('2027-05-03'),
            buyerReference: '20007',
            orderReference: '20007',
            iban: self::IBAN,
            paymentReference: '20007',
            expectedPayableCents: 11900,
            taxCurrency: 'EUR',
            taxCurrencyFactor: 1.0825,
        );
    }

    /**
     * Order with the payment status "completely paid": paid amount (BT-113), amount due 0
     */
    public static function paid(): Invoice
    {
        return new Invoice(
            format: Invoice::FORMAT_XRECHNUNG,
            typeCode: Invoice::TYPE_INVOICE,
            number: '20009',
            issueDate: new DateTimeImmutable('2027-06-01'),
            currency: 'EUR',
            seller: self::seller(),
            buyer: self::buyer(),
            lines: [new InvoiceLine('Kaffeebecher „Classic“', 5.0, 10.0, 5000, TaxCategory::STANDARD, 19.0, 'SW10001')],
            dueDate: new DateTimeImmutable('2027-06-15'),
            deliveryDate: new DateTimeImmutable('2027-06-01'),
            buyerReference: '20009',
            orderReference: '20009',
            iban: self::IBAN,
            paymentReference: '20009',
            expectedPayableCents: 5950,
            paidCents: 5950,
        );
    }
}
