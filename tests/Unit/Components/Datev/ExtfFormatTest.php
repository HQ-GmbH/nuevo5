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
use Nuevo5\Components\Datev\Extf\Booking;
use Nuevo5\Components\Datev\Extf\ExtfFormat;
use Nuevo5\Components\Datev\Extf\ExtfHeader;
use Nuevo5\Components\Datev\Extf\ExtfWriter;
use PHPUnit\Framework\TestCase;

/**
 * Structure of the booking batch as in the sample file of the DATEV Developer Portal and the format description
 * (DATEV document no. 1003221). The expected rows follow batches that were imported into DATEV successfully.
 */
class ExtfFormatTest extends TestCase
{
    public function testFileFollowsTheSampleOfDatev(): void
    {
        $content = ExtfWriter::toString(self::header(), [self::booking(text: 'Hosting "Nov"')]);

        static::assertStringStartsWith('"EXTF";700;21;"Buchungsstapel";13;20261129100000000;;"RE";"";"";1234567;10001;20260101;4;20261101;20261130;"Test";"";1;0;0;"EUR";;"";;;"04";;;"";""' . "\r\n", $content);
        static::assertStringEndsWith("\r\n", $content);
        $rows = explode("\r\n", mb_convert_encoding($content, 'UTF-8', 'Windows-1252'));
        $header = explode(';', $rows[0]);
        static::assertCount(31, $header);
        static::assertSame(['"EXTF"', '700', '21', '"Buchungsstapel"', '13'], \array_slice($header, 0, 5));
        static::assertSame(['1234567', '10001', '20260101', '4', '20261101', '20261130'], \array_slice($header, 10, 6));
        static::assertSame('0', $header[20], 'Festschreibung stays 0: the tax adviser fixes the batch in DATEV');
        static::assertSame('"04"', $header[26]);

        $columns = explode(';', $rows[1]);
        static::assertCount(125, $columns);
        static::assertStringStartsWith('Umsatz (ohne Soll/Haben-Kz);Soll/Haben-Kennzeichen', $rows[1]);
        static::assertSame('EU-Land u. USt-IdNr. (Bestimmung)', $columns[39]);
        static::assertSame('Leistungsdatum', $columns[114]);
        static::assertSame('Beleginfo - Art 1', $columns[20]);

        $data = explode(';', $rows[2]);
        static::assertCount(125, $data);
        static::assertSame(['119,00', '"H"', '"EUR"', '', '', '', '70001', '6100', '"9"', '0511', '"RE-2026-0042"'], \array_slice($data, 0, 11));
        static::assertSame('"Hosting ""Nov"""', $data[13]);
        static::assertSame('', $rows[3]);
    }

    public function testSkr03AndAnsiCharacterSet(): void
    {
        $content = ExtfWriter::toString(self::header(chart: 'SKR03'), [self::booking(text: 'Müller Straße')]);

        static::assertStringContainsString(';"03";', $content);
        static::assertStringContainsString("\"M\xFCller Stra\xDFe\"", $content, 'Windows-1252, not UTF-8');
        static::assertStringContainsString("Gesch\xE4ftspartnerbank", $content);
    }

    public function testForeignCurrencyWithRateAndBaseAmount(): void
    {
        $row = ExtfFormat::dataRow(self::booking(amountCents: 1275, currency: 'USD', rate: 1.1052, baseAmountCents: 1154));

        static::assertSame(['12,75', '"H"', '"USD"', '1,1052', '11,54', '"EUR"'], \array_slice(explode(';', $row), 0, 6));
        static::assertSame([], ExtfFormat::check(self::booking(currency: 'USD', rate: 1.1052, baseAmountCents: 1154)));
        static::assertStringContainsString('ohne Kurs', implode(' ', ExtfFormat::check(self::booking(currency: 'USD'))));
        // Rates below 1 (e.g. GBP) cannot be given in field 4
        static::assertStringContainsString('von 1 bis unter 10000', implode(' ', ExtfFormat::check(self::booking(currency: 'GBP', rate: 0.8312, baseAmountCents: 100))));
    }

    public function testEuFieldsAndServiceDate(): void
    {
        $booking = self::booking(euCountryVatId: 'FR', euRate: 20.0, serviceDate: new DateTimeImmutable('2026-11-04'));
        $without = explode(';', ExtfFormat::dataRow($booking));
        $with = explode(';', ExtfFormat::dataRow($booking, true));

        static::assertSame('"FR"', $without[39]);
        static::assertSame('20,00', $without[40]);
        static::assertSame('', $without[114], 'Leistungsdatum only with the setting');
        static::assertSame('04112026', $with[114]);
        static::assertSame('05,50', ExtfFormat::euRate(5.5));
    }

    public function testChecksOfASingleRow(): void
    {
        static::assertSame([], ExtfFormat::check(self::booking()));

        $text = implode(' ', ExtfFormat::check(self::booking(
            amountCents: 0,
            debitCredit: 'X',
            contraAccount: '61x0',
            taxKey: '9;X',
            number: 'RE 1.2',
            text: str_repeat('x', 61),
        )));
        foreach (['größer als 0', 'Soll/Haben', '61x0', 'BU-Schlüssel „9;X“', 'Belegfeld 1', '60 Zeichen'] as $part) {
            static::assertStringContainsString($part, $text);
        }
        static::assertStringContainsString('Zeilenumbruch', implode(' ', ExtfFormat::check(self::booking(text: "a\nb"))));
        static::assertStringContainsString('Windows-1252', implode(' ', ExtfFormat::check(self::booking(text: 'Preis 5 ₺'))));
    }

    public function testCleaningAndFormats(): void
    {
        static::assertSame('RechnungNr-2026-42Mueller', ExtfFormat::cleanNumber('Rechnung Nr. 2026_42 Müller'));
        static::assertSame(36, \strlen(ExtfFormat::cleanNumber(str_repeat('A', 50))));
        static::assertSame('a b', ExtfFormat::cleanText("a\n\t b"));
        static::assertSame('1234,50', ExtfFormat::amount(123450));
        static::assertSame('0,07', ExtfFormat::amount(7));
        static::assertSame('1,1052', ExtfFormat::rate(1.1052));
        static::assertSame('25,00', ExtfFormat::rate(25.0));
        static::assertSame('2025-07-01', ExtfFormat::fiscalYearStartFor(new DateTimeImmutable('2026-03-01'), 7, 1)->format('Y-m-d'));
        static::assertSame('2026-01-01', ExtfFormat::fiscalYearStartFor(new DateTimeImmutable('2026-03-01'), 1, 1)->format('Y-m-d'));
    }

    public function testBookingSurvivesStorage(): void
    {
        $booking = self::booking(currency: 'USD', rate: 1.1052, baseAmountCents: 1154, euCountryVatId: 'FR', euRate: 20.0, serviceDate: new DateTimeImmutable('2026-11-04'));

        static::assertEquals($booking, Booking::fromArray($booking->toArray()));
    }

    private static function header(string $chart = 'SKR04'): ExtfHeader
    {
        return new ExtfHeader(
            consultantNumber: '1234567',
            clientNumber: '10001',
            fiscalYearStart: new DateTimeImmutable('2026-01-01'),
            accountLength: 4,
            from: new DateTimeImmutable('2026-11-01'),
            to: new DateTimeImmutable('2026-11-30'),
            label: 'Test',
            chart: $chart,
            created: new DateTimeImmutable('2026-11-29 10:00:00'),
        );
    }

    private static function booking(
        int $amountCents = 11900,
        string $debitCredit = 'H',
        string $contraAccount = '6100',
        string $taxKey = '9',
        string $number = 'RE-2026-0042',
        string $text = 'Hosting',
        string $currency = 'EUR',
        ?float $rate = null,
        ?int $baseAmountCents = null,
        string $euCountryVatId = '',
        ?float $euRate = null,
        ?DateTimeImmutable $serviceDate = null,
    ): Booking {
        return new Booking($amountCents, $debitCredit, $currency, '70001', $contraAccount, $taxKey, new DateTimeImmutable('2026-11-05'), $number, $text, $rate, $baseAmountCents, $euCountryVatId, $euRate, $serviceDate);
    }
}
