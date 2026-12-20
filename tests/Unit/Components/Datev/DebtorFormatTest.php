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

namespace Shopware\Tests\Unit\Components\Datev;

use DateTimeImmutable;
use Nuevo5\Components\Datev\DatevDocument;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DebtorRecordBuilder;
use Nuevo5\Components\Datev\Extf\Debtor;
use Nuevo5\Components\Datev\Extf\DebtorFormat;
use Nuevo5\Components\Datev\Extf\ExtfFormat;
use Nuevo5\Components\Datev\Extf\ExtfHeader;
use PHPUnit\Framework\TestCase;

/**
 * Customer master data in the DATEV format "Debitoren/Kreditoren" as in the format description of the DATEV Developer
 * Portal (header version 700, format category 16, format version 5, 254 fields).
 */
class DebtorFormatTest extends TestCase
{
    public function testHeaderAndColumnsFollowTheFormatDescription(): void
    {
        $header = new ExtfHeader('1234567', '10001', new DateTimeImmutable('2026-01-01'), 4, new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-11-30'), 'ignored', 'SKR03', 'AB', new DateTimeImmutable('2026-11-29 10:00:00'));

        // Same layout as the sample header for master data of the format description
        static::assertSame('"EXTF";700;16;"Debitoren/Kreditoren";5;20261129100000000;;"RE";"";"";1234567;10001;20260101;4;;;"";"";;;;"";;"";;;"03";;;"";""', DebtorFormat::headerRow($header));
        $columns = DebtorFormat::columns();
        static::assertCount(DebtorFormat::FIELD_COUNT, $columns);
        static::assertSame('Konto', $columns[0]);
        static::assertSame('EU-UStID', $columns[9]);
        static::assertSame('IBAN-Nr. 1', $columns[44]);
        static::assertSame('Kundennummer', $columns[98]);
        static::assertSame('Bankleitzahl 6', $columns[164]);
        static::assertSame('Nummer Fremdsystem', $columns[219]);
        static::assertSame('Letzte Frist', $columns[253]);
    }

    public function testCompanyWithVatIdAndForeignZipCode(): void
    {
        $settings = new DatevSettings(debtorMode: DatevSettings::DEBTORS_PER_CUSTOMER);
        $document = self::document('NL', 'NL 123456789B01', ['company' => 'Voorbeeld B.V.', 'firstname' => 'Jan', 'lastname' => 'Jansen', 'street' => 'Kerkstraat 1', 'zipcode' => '1012 AB', 'city' => 'Amsterdam', 'email' => 'info@example.org']);
        $debtor = DebtorRecordBuilder::build($document, '20001', $settings, ['iban' => 'NL91 ABNA 0417 1643 00', 'bic' => 'ABNANL2A']);

        static::assertSame(Debtor::TYPE_COMPANY, $debtor->addresseeType);
        static::assertSame(['NL', '123456789B01'], [$debtor->euCountry, $debtor->euVatId]);
        static::assertSame(['', '1012 AB Amsterdam'], [$debtor->zipcode, $debtor->city], 'DATEV takes digits only in the zip code');
        $fields = explode(';', DebtorFormat::dataRow($debtor));
        static::assertCount(DebtorFormat::FIELD_COUNT, $fields);
        static::assertSame('20001', $fields[0]);
        static::assertSame('"Voorbeeld B.V."', $fields[1]);
        static::assertSame('', $fields[3], 'No name of a person for a company');
        static::assertSame('"2"', $fields[6]);
        static::assertSame(['"NL"', '"123456789B01"'], [$fields[8], $fields[9]]);
        static::assertSame(['"STR"', '"Kerkstraat 1"', '', '"1012 AB Amsterdam"', '"NL"'], [$fields[14], $fields[15], $fields[17], $fields[18], $fields[19]]);
        static::assertSame('"info@example.org"', $fields[32]);
        static::assertSame(['"NL"', '"NL91ABNA0417164300"', '"ABNANL2A"', '"1"'], [$fields[43], $fields[44], $fields[46], $fields[48]]);
        static::assertSame('"30001"', $fields[98]);
        static::assertSame([], DebtorFormat::check($debtor, 4));
    }

    public function testPersonWithoutBankDataAndCollectiveAccount(): void
    {
        $document = self::document('DE', '', ['firstname' => 'Erika', 'lastname' => 'Mustermann', 'street' => 'Hauptstraße 1', 'zipcode' => '12345', 'city' => 'Berlin']);
        $debtor = DebtorRecordBuilder::build($document, '20001', new DatevSettings(debtorMode: DatevSettings::DEBTORS_PER_CUSTOMER));
        $fields = explode(';', DebtorFormat::dataRow($debtor));
        static::assertSame(['', '', '"Mustermann"', '"Erika"', '', '"1"'], \array_slice($fields, 1, 6));
        static::assertSame(['', ''], [$fields[8], $fields[9]]);
        static::assertSame('"12345"', $fields[17]);
        static::assertSame('', $fields[44], 'IBAN only if given');
        $encoded = ExtfFormat::encode(DebtorFormat::dataRow($debtor));
        static::assertStringContainsString('"Hauptstra' . "\xDF" . 'e 1"', $encoded, 'Windows-1252');

        $byCountry = new DatevSettings(collectiveDebtor: '10000', debtorsByCountry: ['AT' => '10100']);
        static::assertSame('Sammeldebitor', DebtorRecordBuilder::build($document, '10000', $byCountry)->name);
        static::assertSame('Sammeldebitor AT', DebtorRecordBuilder::build(self::document('AT', '', []), '10100', $byCountry)->name);
        $collective = DebtorRecordBuilder::build($document, '10000', $byCountry, ['iban' => 'DE02120300000000202051']);
        static::assertSame(['', '', ''], [$collective->street, $collective->iban, $collective->email], 'No personal data on a collective account');
        static::assertSame(Debtor::TYPE_NONE, $collective->addresseeType);

        static::assertNotSame([], DebtorFormat::check(new Debtor('1000', Debtor::TYPE_PERSON), 4), 'Personal accounts have one digit more than general ledger accounts');
    }

    public function testVatIdSplit(): void
    {
        static::assertSame(['EL', '123456789'], DebtorRecordBuilder::splitVatId('EL123456789'));
        static::assertSame(['AT', 'U12345678'], DebtorRecordBuilder::splitVatId('at u12345678'));
        static::assertSame(['', ''], DebtorRecordBuilder::splitVatId('12345'));
    }

    /**
     * @param array<string, string> $address
     */
    private static function document(string $country, string $vatId, array $address): DatevDocument
    {
        return new DatevDocument(
            id: 1, type: DatevDocument::TYPE_INVOICE, number: 'RE-1', date: new DateTimeImmutable('2026-11-05'), amountCents: 100,
            orderId: 7, orderNumber: '20005', orderDate: new DateTimeImmutable('2026-11-03'), customerId: 42, customerNumber: '30001',
            customerGroup: 'EK', customerName: 'Kunde', billingCountry: $country, shippingCountry: $country, vatId: $vatId,
            taxFree: false, currency: 'EUR', currencyFactor: 1.0, positions: [], address: $address,
        );
    }
}
