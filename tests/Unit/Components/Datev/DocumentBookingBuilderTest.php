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
use Nuevo5\Components\Datev\DocumentBookingBuilder;
use Nuevo5\Components\Datev\DocumentResult;
use Nuevo5\Components\Datev\Extf\Booking;
use Nuevo5\Components\Datev\Extf\ExtfFormat;
use Nuevo5\Components\EInvoice\EInvoiceSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentBookingBuilderTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: array<string, string>}>
     */
    public static function charts(): iterable
    {
        yield 'SKR 03' => ['SKR03', ['goods19' => '8400', 'goods7' => '8300', 'discount19' => '8790', 'credit19' => '8720', 'ic' => '8125', 'export' => '8120', 'oss' => '8320', 'voucher' => '1796', 'roundingIncome' => '8603']];
        yield 'SKR 04' => ['SKR04', ['goods19' => '4400', 'goods7' => '4300', 'discount19' => '4790', 'credit19' => '4720', 'ic' => '4125', 'export' => '4120', 'oss' => '4320', 'voucher' => '3786', 'roundingIncome' => '4830']];
    }

    /**
     * @param array<string, string> $accounts
     */
    #[DataProvider('charts')]
    public function testDomesticInvoiceWithShippingAndDiscount(string $chart, array $accounts): void
    {
        // 100,00 goods 19 %, 4,20 shipping 19 %, voucher -10,00 at 19 %, 50,00 goods 7 %
        $result = $this->build(self::document(positions: [
            self::position(100.0, 19),
            self::position(4.2, 19, shipping: true),
            self::position(-10.0, 19, modus: 2, code: 'RABATT10'),
            self::position(50.0, 7),
        ], amountCents: 16560), self::settings($chart));

        static::assertSame([], $result->errors);
        $rows = self::rows($result);
        // Tax 19 % of 94,20 = 17,90 spread: goods and shipping 124,00 on the revenue account, discount 11,90; 7 %: 53,50
        static::assertSame([
            ['12400', 'S', $accounts['goods19'], ''],
            ['1190', 'H', $accounts['discount19'], ''],
            ['5350', 'S', $accounts['goods7'], ''],
        ], $rows);
        static::assertSame('10000', $result->bookings[0]->account);
        static::assertSame('RE-2026-1001', $result->bookings[0]->documentNumber);
        static::assertSame('RE RE-2026-1001 Beispiel GmbH', $result->bookings[0]->text);
        static::assertSame([], ExtfFormat::check($result->bookings[0]));
    }

    /**
     * The tax of a document with positions of its own is the one printed on it, not calculated again for every part of an
     * invoice: three parts add up to the invoice, also if the voucher makes a tax rate negative.
     *
     * @param array<string, string> $accounts
     */
    #[DataProvider('charts')]
    public function testStoredPositionsOfAPart(string $chart, array $accounts): void
    {
        $part = static fn (float $net, float $gross, float $rate, int $modus = 0): array => ['amount' => $gross] + self::position($net, $rate, modus: $modus);
        $result = $this->build(self::document(type: DatevDocument::TYPE_CANCELLATION, positions: [
            $part(20.0, 21.4, 7),
            $part(-2.21, -2.63, 19, 2),
        ], amountCents: 1877, storedPositions: true), self::settings($chart));
        static::assertSame([[], []], [$result->errors, $result->warnings]);
        static::assertSame([['263', 'S', $accounts['discount19']], ['2140', 'H', $accounts['goods7']]], self::sorted($result));

        // 19 % of 16.80 is 3.19; 3.20 was printed
        $result = $this->build(self::document(type: DatevDocument::TYPE_CANCELLATION, positions: [$part(16.8, 20.0, 19)], amountCents: 2000, storedPositions: true), self::settings($chart));
        static::assertSame([['2000', 'H', $accounts['goods19']]], self::sorted($result));
    }

    /**
     * @param array<string, string> $accounts
     */
    #[DataProvider('charts')]
    public function testCreditNoteAndCancellation(string $chart, array $accounts): void
    {
        $credit = $this->build(self::document(type: DatevDocument::TYPE_CREDIT, positions: [self::position(100.0, 19)], amountCents: 11900), self::settings($chart));
        static::assertSame([['11900', 'H', $accounts['goods19'], '']], self::rows($credit), 'Default: credit notes reduce the revenue account of the invoice');

        $asReduction = $this->build(
            self::document(type: DatevDocument::TYPE_CREDIT, positions: [self::position(100.0, 19)], amountCents: 11900),
            self::settings($chart, ['creditNotes' => DatevSettings::CREDIT_NOTES_REDUCTION])
        );
        static::assertSame([['11900', 'H', $accounts['credit19'], '']], self::rows($asReduction));

        $cancellation = $this->build(self::document(type: DatevDocument::TYPE_CANCELLATION, positions: [self::position(100.0, 19)], amountCents: 11900, sharesInvoiceNumber: true), self::settings($chart));
        static::assertSame([['11900', 'H', $accounts['goods19'], '']], self::rows($cancellation), 'Stornorechnung reverses the invoice');
        static::assertStringStartsWith('SR ', $cancellation->bookings[0]->text);
        static::assertStringContainsString('ohne eigene Nummer', implode(' ', $cancellation->warnings));
    }

    /**
     * @param array<string, string> $accounts
     */
    #[DataProvider('charts')]
    public function testTaxFreeOrders(string $chart, array $accounts): void
    {
        $intraCommunity = $this->build(self::document(billing: 'FR', shipping: 'FR', vatId: 'FR 12 345678901', taxFree: true, positions: [self::position(100.0, 0)], amountCents: 10000), self::settings($chart));
        static::assertSame([['10000', 'S', $accounts['ic'], '']], self::rows($intraCommunity));
        static::assertSame('FR12345678901', $intraCommunity->bookings[0]->euCountryVatId, 'EU country and VAT ID for the recapitulative statement');

        $withoutVatId = $this->build(self::document(billing: 'AT', shipping: 'AT', taxFree: true, positions: [self::position(100.0, 0)], amountCents: 10000), self::settings($chart));
        static::assertStringContainsString('ohne USt-IdNr.', implode(' ', $withoutVatId->warnings));

        $export = $this->build(self::document(billing: 'CH', shipping: 'CH', taxFree: true, positions: [self::position(80.0, 0), self::position(5.0, 0, shipping: true)], amountCents: 8500), self::settings($chart));
        static::assertSame([['8500', 'S', $accounts['export'], '']], self::rows($export));
    }

    /**
     * @param array<string, string> $accounts
     */
    #[DataProvider('charts')]
    public function testDistanceSaleWithTaxOfTheDestinationCountry(string $chart, array $accounts): void
    {
        $document = self::document(billing: 'FR', shipping: 'FR', positions: [self::position(100.0, 20)], amountCents: 12000);

        $oss = $this->build($document, self::settings($chart), ['FR']);
        static::assertSame([['12000', 'S', $accounts['oss'], '10']], self::rows($oss));
        static::assertSame('FR', $oss->bookings[0]->euCountryVatId);
        static::assertSame(20.0, $oss->bookings[0]->euRate);
        $row = explode(';', ExtfFormat::dataRow($oss->bookings[0]));
        static::assertSame(['"FR"', '20,00'], [$row[39], $row[40]]);

        // Without tax rules for France the shop charges German tax: domestic (threshold not reached)
        $domestic = $this->build(self::document(billing: 'FR', shipping: 'FR', positions: [self::position(100.0, 19)], amountCents: 11900), self::settings($chart));
        static::assertSame([['11900', 'S', $accounts['goods19'], '']], self::rows($domestic));

        // An account per country wins over the general OSS account
        $perCountry = $this->build($document, self::settings($chart, ['accounts' => ['revenue.oss.FR' => ['account' => '4321', 'taxKey' => '10']]]), ['FR']);
        static::assertSame([['12000', 'S', '4321', '10']], self::rows($perCountry));
    }

    /**
     * @param array<string, string> $accounts
     */
    #[DataProvider('charts')]
    public function testMultiPurposeVoucherIsAMeansOfPayment(string $chart, array $accounts): void
    {
        $result = $this->build(
            self::document(positions: [self::position(100.0, 19), self::position(-50.0, 0, modus: 2, code: 'GESCHENK50')], amountCents: 6900),
            self::settings($chart, ['multiPurposeVouchers' => ['GESCHENK50']])
        );

        static::assertSame([], $result->errors);
        static::assertSame([['11900', 'S', $accounts['goods19'], ''], ['5000', 'H', $accounts['voucher'], '']], self::rows($result));

        $taxed = $this->build(
            self::document(positions: [self::position(100.0, 19), self::position(-42.02, 19, modus: 2, code: 'GESCHENK50')], amountCents: 6900),
            self::settings($chart, ['multiPurposeVouchers' => ['GESCHENK50']])
        );
        static::assertStringContainsString('mit 19 % Steuer berechnet', implode(' ', $taxed->warnings));
    }

    /**
     * @param array<string, string> $accounts
     */
    #[DataProvider('charts')]
    public function testRoundingDifferenceAndChangedOrder(string $chart, array $accounts): void
    {
        $rounding = $this->build(self::document(positions: [self::position(100.0, 19)], amountCents: 11901), self::settings($chart));
        static::assertSame([['11900', 'S', $accounts['goods19'], ''], ['1', 'S', $accounts['roundingIncome'], '']], self::rows($rounding));
        static::assertStringContainsString('Rundungsdifferenz von 0,01', implode(' ', $rounding->warnings));

        $changed = $this->build(self::document(positions: [self::position(100.0, 19)], amountCents: 15000), self::settings($chart));
        static::assertStringContainsString('weicht von den Positionen der Bestellung', implode(' ', $changed->errors));

        // Document stored with its net amount (setting "netto" of the document)
        $net = $this->build(self::document(positions: [self::position(100.0, 19)], amountCents: 10000), self::settings($chart));
        static::assertSame([], $net->errors);
    }

    public function testForeignCurrency(): void
    {
        $result = $this->build(self::document(currency: 'USD', factor: 1.1052, positions: [self::position(10.71, 19)], amountCents: 1274), self::settings('SKR04'));

        static::assertSame([], $result->errors);
        static::assertSame(1.1052, $result->bookings[0]->rate);
        static::assertSame(1153, $result->bookings[0]->baseAmountCents);
        static::assertSame(['12,74', '"S"', '"USD"', '1,1052', '11,53', '"EUR"'], \array_slice(explode(';', ExtfFormat::dataRow($result->bookings[0])), 0, 6));

        $pound = $this->build(self::document(currency: 'GBP', factor: 0.83, positions: [self::position(10.0, 19)], amountCents: 1190), self::settings('SKR04'));
        static::assertStringContainsString('von 1 bis unter 10000', implode(' ', $pound->errors));
    }

    public function testMissingAccountsAndDebtors(): void
    {
        $settings = self::settings('SKR04');
        $data = $settings->toArray();
        unset($data['accounts']['revenue.domestic.7']);
        $data['collectiveDebtor'] = '';
        $result = $this->build(self::document(positions: [self::position(50.0, 7)], amountCents: 5350), DatevSettings::fromStored($data));

        $text = implode(' ', $result->errors);
        static::assertStringContainsString('Konto fehlt: Erlöse Inland 7 % (revenue.domestic.7)', $text);
        static::assertStringContainsString('Sammeldebitor fehlt', $text);
    }

    public function testDebtorsPerCustomerCountryAndGroup(): void
    {
        $builder = new DocumentBookingBuilder();
        $errors = [];
        $perCustomer = self::settings('SKR04', ['debtorMode' => DatevSettings::DEBTORS_PER_CUSTOMER]);
        static::assertSame('20001', $builder->debtor(self::document(customerNumber: '20001'), $perCustomer, $errors));
        static::assertSame('10042', $builder->debtor(self::document(customerNumber: 'K-77'), $perCustomer, $errors), 'range start + customer ID');
        static::assertSame([], $errors);
        $offset = self::settings('SKR04', ['debtorMode' => DatevSettings::DEBTORS_PER_CUSTOMER, 'debtorSource' => DatevSettings::DEBTOR_SOURCE_OFFSET]);
        static::assertSame('10042', $builder->debtor(self::document(customerNumber: '20001'), $offset, $errors));

        $collective = self::settings('SKR04', ['debtorsByCountry' => ['AT' => '12000'], 'debtorsByCustomerGroup' => ['H' => '13000']]);
        static::assertSame('12000', $builder->debtor(self::document(billing: 'AT'), $collective, $errors));
        static::assertSame('13000', $builder->debtor(self::document(group: 'H'), $collective, $errors));
        static::assertSame('10000', $builder->debtor(self::document(), $collective, $errors));
        static::assertSame([], $errors);
    }

    public function testSpreadKeepsTheTotal(): void
    {
        static::assertSame([1900, 80, -190], DocumentBookingBuilder::spread(1790, [10000, 420, -1000]));
        static::assertSame([2, 1], DocumentBookingBuilder::spread(3, [1, 1]));
        static::assertSame([0, 0], DocumentBookingBuilder::spread(5, [0, 0]));
    }

    /**
     * @param list<string> $ossCountries
     */
    private function build(DatevDocument $document, DatevSettings $settings, array $ossCountries = []): DocumentResult
    {
        return (new DocumentBookingBuilder())->build($document, $settings, new EInvoiceSettings(sellerCountry: 'DE'), $ossCountries);
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private static function rows(DocumentResult $result): array
    {
        return array_map(static fn (Booking $booking): array => [(string) $booking->amountCents, $booking->debitCredit, $booking->contraAccount, $booking->taxKey], $result->bookings);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private static function settings(string $chart, array $changes = []): DatevSettings
    {
        $settings = (new DatevSettings(consultantNumber: '1234567', clientNumber: '10001', collectiveDebtor: '10000'))->withChart($chart, true);
        if ($changes === []) {
            return $settings;
        }
        if (isset($changes['accounts'])) {
            $changes['accounts'] = $changes['accounts'] + $settings->accounts;
        }
        [$changed, $errors] = DatevSettings::validate($changes, $settings);
        static::assertSame([], $errors);

        return $changed;
    }

    /**
     * @return array<string, mixed>
     */
    private static function position(float $net, float $rate, int $modus = 0, string $code = 'SW10001', bool $shipping = false): array
    {
        return ['quantity' => 1, 'amount_netto' => $net, 'tax' => $rate, 'modus' => $modus, 'articleordernumber' => $code, 'name' => 'Position', 'shipping' => $shipping];
    }

    /**
     * @param list<array<string, mixed>> $positions
     */
    private static function document(
        string $type = DatevDocument::TYPE_INVOICE,
        array $positions = [],
        int $amountCents = 0,
        string $billing = 'DE',
        string $shipping = 'DE',
        string $vatId = '',
        bool $taxFree = false,
        string $currency = 'EUR',
        float $factor = 1.0,
        string $customerNumber = '20001',
        string $group = 'EK',
        bool $sharesInvoiceNumber = false,
        bool $storedPositions = false,
    ): DatevDocument {
        return new DatevDocument(
            id: 1,
            type: $type,
            number: 'RE-2026-1001',
            date: new DateTimeImmutable('2026-11-05'),
            amountCents: $amountCents,
            orderId: 7,
            orderNumber: '20005',
            orderDate: new DateTimeImmutable('2026-11-03'),
            customerId: 42,
            customerNumber: $customerNumber,
            customerGroup: $group,
            customerName: 'Beispiel GmbH',
            billingCountry: $billing,
            shippingCountry: $shipping,
            vatId: $vatId,
            taxFree: $taxFree,
            currency: $currency,
            currencyFactor: $factor,
            positions: $positions,
            sharesInvoiceNumber: $sharesInvoiceNumber,
            storedPositions: $storedPositions,
        );
    }

    /**
     * Amount, side and account of the bookings, smallest amount first.
     *
     * @return list<list<string>>
     */
    private static function sorted(DocumentResult $result): array
    {
        $rows = array_map(static fn (array $row): array => \array_slice($row, 0, 3), self::rows($result));
        usort($rows, static fn (array $a, array $b): int => (int) $a[0] <=> (int) $b[0]);

        return $rows;
    }
}
