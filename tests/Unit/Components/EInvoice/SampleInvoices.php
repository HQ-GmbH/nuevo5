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

    public static function domestic(string $format): Invoice
    {
        // Gross shop: 2 x 11.90 (19 %), 1 x 5.35 (7 %), shipping 4.90 (19 %), voucher -5.00 (19 %)
        // Net per line as the shop rounds it: 20.00, 5.00, 4.12, voucher 4.20
        return new Invoice(
            format: $format,
            typeCode: Invoice::TYPE_INVOICE,
            number: '20001',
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
            paymentReference: '20001',
            // 23.80 + 5.35 + 4.90 - 5.00 = 29.05 as the shop shows it
            expectedPayableCents: 2905,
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
}
