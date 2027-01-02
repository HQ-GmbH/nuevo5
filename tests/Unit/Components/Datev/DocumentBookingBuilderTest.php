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
use Nuevo5\Math\Rounding;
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
        // One booking per position. Tax 19 % of 94,20 = 17,90 spread: goods 119,00 and shipping 5,00 on the revenue
        // account, discount 11,90; 7 %: 53,50
        static::assertSame([
            ['11900', 'S', $accounts['goods19'], ''],
            ['500', 'S', $accounts['goods19'], ''],
            ['1190', 'H', $accounts['discount19'], ''],
            ['5350', 'S', $accounts['goods7'], ''],
        ], $rows);
        static::assertSame('10000', $result->bookings[0]->account);
        static::assertSame('RE-2026-1001', $result->bookings[0]->documentNumber);
        static::assertSame('RE RE-2026-1001 SW10001 Position', $result->bookings[0]->text);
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
        static::assertSame([['8000', 'S', $accounts['export'], ''], ['500', 'S', $accounts['export'], '']], self::rows($export));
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
     * A discount promotion is booked as every other discount of the order, whatever its rate and the settings for vouchers
     * say. Without a type the settings decide as before.
     *
     * @param array<string, mixed>                                $order     arguments of document()
     * @param list<array{0: float, 1: float, 2: float, 3?: bool}> $goods     net, gross, rate and true for shipping costs
     * @param list<array{0: float, 1: float, 2: float}>           $promotion net, gross and rate per position
     * @param list<array{0: string, 1: string, 2: string}>        $expected  bookings of the promotion on an invoice: amount, account and tax key
     */
    #[DataProvider('discountPromotions')]
    public function testDiscountPromotionIsAlwaysADiscount(array $order, string $reverseCharge, array $goods, array $promotion, array $expected): void
    {
        $line = static fn (array $amounts, array $more = []): array => $more + ['amount' => $amounts[1]] + self::position($amounts[0], $amounts[2], shipping: $amounts[3] ?? false);
        $withTax = !($order['taxFree'] ?? false);
        $amountCents = (int) round(array_sum(array_column([...$goods, ...$promotion], 1)) * 100);
        $zero = array_filter($promotion, static fn (array $amounts): bool => $amounts[2] > 0) === [];
        $accounts = ['revenue.reverseChargeDomestic' => ['account' => '8337', 'taxKey' => '']];
        $taxSettings = new EInvoiceSettings(sellerCountry: 'DE', reverseChargeTaxFree: $reverseCharge);
        foreach (DatevDocument::TYPES as $type) {
            $build = static function (array $position, array $changes) use ($order, $goods, $promotion, $line, $type, $amountCents, $accounts, $taxSettings): DocumentResult {
                $positions = [...array_map($line, $goods), ...array_map(static fn (array $amounts): array => $line($amounts, $position), $promotion)];

                return (new DocumentBookingBuilder())->build(
                    self::document(...['type' => $type, 'positions' => $positions, 'amountCents' => $amountCents, 'storedPositions' => true] + $order),
                    self::settings('SKR03', ['accounts' => $accounts] + $changes),
                    $taxSettings,
                    ['FR']
                );
            };
            $side = $type === DatevDocument::TYPE_INVOICE ? 'H' : 'S';
            $voucher = ['modus' => 2, 'articleordernumber' => 'AKTION'];
            $typed = $voucher + ['voucher_type' => 'discount'];
            $rows = array_map(static fn (array $row): array => [$row[0], $side, $row[1], $row[2]], $expected);
            // Every other discount of the same order: customer group discount
            static::assertSame($rows, \array_slice(self::rows($build(['modus' => 3], [])), \count($goods)), $type);

            foreach ([
                [[], false],
                [['taxFreeVouchersMultiPurpose' => true], false],
                [['multiPurposeVouchers' => ['AKTION']], true],
                [['singlePurposeVouchers' => ['AKTION'], 'taxFreeVouchersMultiPurpose' => true], true],
            ] as [$changes, $hint]) {
                $result = $build($typed, $changes);
                static::assertSame([], $result->errors);
                static::assertSame($rows, \array_slice(self::rows($result), \count($goods)), $type);
                static::assertSame($hint, str_contains(implode(' ', $result->warnings), '„AKTION“ steht in den DATEV-Einstellungen als Gutschein, ist aber eine Rabattaktion'));
                static::assertStringNotContainsString('Zahlungsmittel', implode(' ', $result->warnings));

                // Debit = credit: the customer owes the amount of the document; revenue and tax are that amount as well
                $sign = $type === DatevDocument::TYPE_INVOICE ? 1 : -1;
                static::assertSame($sign * $amountCents, array_sum(array_map(static fn (Booking $booking): int => ($booking->debitCredit === Booking::DEBIT ? 1 : -1) * $booking->amountCents, $result->bookings)));
                static::assertSame($amountCents, array_sum(array_column($result->positions, 'net')) + array_sum(array_column($result->positions, 'tax')));
                $withTax || static::assertSame(0, array_sum(array_column($result->positions, 'tax')));
                foreach ($result->bookings as $booking) {
                    static::assertSame([], ExtfFormat::check($booking));
                }
            }

            // Without a type, or with one this version does not know: as before
            foreach ([$voucher, $voucher + ['voucher_type' => null], $voucher + ['voucher_type' => 'later-type']] as $untyped) {
                static::assertSame($rows, \array_slice(self::rows($build($untyped, [])), \count($goods)));
                $asVoucher = array_map(static fn (array $row): array => [$row[0], $side, '1796', ''], $expected);
                static::assertSame($zero ? $asVoucher : $rows, \array_slice(self::rows($build($untyped, ['taxFreeVouchersMultiPurpose' => true])), \count($goods)));
                static::assertSame($zero ? $asVoucher : $rows, \array_slice(self::rows($build($untyped, ['multiPurposeVouchers' => ['AKTION']])), \count($goods)));
            }
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, list<array{0: float, 1: float, 2: float, 3?: bool}>, list<array{float, float, float}>, list<array{string, string, string}>}>
     */
    public static function discountPromotions(): iterable
    {
        $off = EInvoiceSettings::REVERSE_CHARGE_OFF;
        $goods = [[100.0, 119.0, 19.0]];
        yield '0 %' => [[], $off, $goods, [[-20.0, -20.0, 0.0]], [['2000', '8290', '']]];
        yield '19 %' => [[], $off, $goods, [[-16.81, -20.0, 19.0]], [['2000', '8790', '']]];
        yield 'auto, per tax rate' => [[], $off, [[100.0, 119.0, 19.0], [100.0, 107.0, 7.0]], [[-10.0, -11.9, 19.0], [-10.0, -10.7, 7.0]], [['1190', '8790', ''], ['1070', '8780', '']]];
        // 20.00 for products of 14.18: the customer pays the shipping costs only
        yield 'reduced, 19 %' => [[], $off, [[11.92, 14.18, 19.0], [4.12, 4.9, 19.0, true]], [[-11.92, -14.18, 19.0]], [['1418', '8790', '']]];
        yield 'reduced, 0 %' => [[], $off, [[11.92, 14.18, 19.0], [4.12, 4.9, 19.0, true]], [[-14.18, -14.18, 0.0]], [['1418', '8290', '']]];
        $free = [[100.0, 100.0, 0.0]];
        $discount = [[-20.0, -20.0, 0.0]];
        yield 'export' => [['billing' => 'CH', 'shipping' => 'CH', 'taxFree' => true], $off, $free, $discount, [['2000', '8120', '']]];
        $france = ['billing' => 'FR', 'shipping' => 'FR', 'vatId' => 'FR12345678901'];
        yield 'intra-community supply' => [$france + ['taxFree' => true], $off, $free, $discount, [['2000', '8125', '']]];
        yield 'tax-free in the country of the seller' => [['taxFree' => true], $off, $free, $discount, [['2000', '8100', '']]];
        yield 'reverse charge EU' => [$france + ['taxFree' => true], EInvoiceSettings::REVERSE_CHARGE_EU, $free, $discount, [['2000', '8336', '']]];
        yield 'reverse charge in the country of the seller' => [['taxFree' => true], EInvoiceSettings::REVERSE_CHARGE_DOMESTIC, $free, $discount, [['2000', '8337', '']]];
        yield 'OSS' => [$france, $off, [[100.0, 120.0, 20.0]], [[-10.0, -12.0, 20.0]], [['1200', '8320', '10']]];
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

    /**
     * The same article twice and a surcharge on the same account: three bookings with the text of their position, never
     * one sum. The odd cent of the tax goes to the largest remainder.
     */
    public function testEveryPositionIsABookingOfItsOwn(): void
    {
        $result = $this->build(self::document(positions: [
            ['name' => 'Schraube M4 &amp; Mutter', 'quantity' => 3] + self::position(0.33, 19),
            ['name' => 'Schraube M4 &amp; Mutter'] + self::position(0.33, 19),
            ['name' => 'Zuschlag <b>für</b> Łódź'] + self::position(0.34, 19, modus: 4, code: 'sw-surcharge'),
            ['name' => str_repeat('Lange Bezeichnung ', 10)] + self::position(10.0, 19),
        ], amountCents: 1309), self::settings('SKR03'));

        static::assertSame([], $result->errors);
        static::assertSame([['39', 'S', '8400', ''], ['39', 'S', '8400', ''], ['41', 'S', '8400', ''], ['1190', 'S', '8400', '']], self::rows($result));
        static::assertSame(
            ['RE RE-2026-1001 SW10001 Schraube M4 & Mutter', 'RE RE-2026-1001 SW10001 Schraube M4 & Mutter', 'RE RE-2026-1001 sw-surcharge Zuschlag für Lódz', 'RE RE-2026-1001 SW10001 Lange Bezeichnung Lange Bezeichnung'],
            array_map(static fn (Booking $booking): string => $booking->text, $result->bookings)
        );
        foreach ($result->bookings as $booking) {
            static::assertSame(['10000', 'RE-2026-1001', '2026-11-05'], [$booking->account, $booking->documentNumber, $booking->documentDate->format('Y-m-d')]);
        }
        static::assertSame([1, 2, 3, 4], array_column($result->details, 'position'));
        static::assertSame(
            ['position' => 1, 'invoicePosition' => null, 'code' => 'SW10001', 'name' => 'Schraube M4 & Mutter', 'quantity' => 3.0, 'net' => 33, 'rate' => 19.0, 'tax' => 6, 'gross' => 39, 'account' => '8400', 'booked' => true],
            $result->positions[0]
        );
    }

    public function testPositionsWithoutAmountAreReportedNotBooked(): void
    {
        $free = ['name' => 'Gratisartikel'] + self::position(0.0, 0, modus: 1, code: 'GRATIS');
        $result = $this->build(self::document(positions: [self::position(100.0, 19), $free, ['quantity' => 0] + self::position(5.0, 19)], amountCents: 11900), self::settings('SKR03'));
        static::assertSame([], $result->errors);
        static::assertSame([], $result->warnings);
        static::assertCount(1, $result->bookings);
        static::assertSame([true, false, false], array_column($result->positions, 'booked'));
        static::assertSame('GRATIS', $result->positions[1]['code']);

        // Only free articles: nothing to book, but no error that stops the final export
        $nothing = $this->build(self::document(positions: [$free], amountCents: 0), self::settings('SKR03'));
        static::assertSame([], $nothing->errors);
        static::assertSame([], $nothing->bookings);
        static::assertStringContainsString('keine Buchung', implode(' ', $nothing->warnings));
        static::assertSame(['Beleg ohne Beträge.'], $this->build(self::document(positions: [], amountCents: 0), self::settings('SKR03'))->errors);

        // A document with errors is not exported, none of its positions counts as booked
        $changed = $this->build(self::document(positions: [self::position(100.0, 19)], amountCents: 15000), self::settings('SKR03'));
        static::assertSame([false], array_column($changed->positions, 'booked'));
    }

    /**
     * DATEV accepts no base amount of 0.00: positions worth less than half a cent get one from another position, the sum of
     * the document stays the same and the final export is not stopped.
     *
     * @param list<array{0: float, 1: int}> $positions net and rate
     * @param list<int>                     $expected  base amounts of the bookings in cents
     */
    #[DataProvider('tinyAmounts')]
    public function testTinyAmountsInForeignCurrency(float $factor, array $positions, int $amountCents, array $expected, int $notBooked): void
    {
        $result = $this->build(self::document(
            currency: 'CZK',
            factor: $factor,
            positions: array_map(static fn (array $position): array => ['amount' => round($position[0] * (1 + $position[1] / 100), 2)] + self::position($position[0], $position[1]), $positions),
            amountCents: $amountCents,
            storedPositions: true
        ), self::settings('SKR03'));

        static::assertSame([], $result->errors);
        static::assertSame($expected, array_map(static fn (Booking $booking): ?int => $booking->baseAmountCents, $result->bookings));
        static::assertCount($notBooked, array_filter($result->positions, static fn (array $position): bool => !$position['booked']));
        static::assertSame($notBooked > 0, str_contains(implode(' ', $result->warnings), 'Gegenwert unter 0,01 EUR'));
        foreach ($result->bookings as $booking) {
            static::assertSame([], ExtfFormat::check($booking));
        }
    }

    /**
     * @return iterable<string, array{float, list<array{0: float, 1: int}>, int, list<int>, int}>
     */
    public static function tinyAmounts(): iterable
    {
        // 119.00 CZK / 25 = 4.76 EUR, 0.10 CZK = 0.004 EUR
        yield 'one beside a large one of the same account' => [25.0, [[100.0, 19], [0.08, 19]], 11910, [475, 1], 0];
        yield 'several of one account' => [25.0, [[100.0, 19], [0.08, 19], [0.08, 19], [0.08, 19]], 11930, [474, 1, 1, 1], 0];
        yield 'on another account than the large one' => [25.0, [[100.0, 19], [0.09, 7]], 11910, [475, 1], 0];
        yield 'nothing but tiny amounts' => [25.0, [[0.08, 19], [0.08, 19]], 20, [1], 1];
        yield 'a single one' => [25.0, [[0.08, 19]], 10, [], 1];
    }

    /**
     * A part of an invoice: position numbers of the document and of the invoice, tax as stored, not calculated again.
     */
    public function testNumbersOfThePositionsOfAPart(): void
    {
        $result = $this->build(self::document(type: DatevDocument::TYPE_CANCELLATION, positions: [
            ['position' => 1, 'invoicePosition' => 4, 'quantity' => 2, 'amount' => 0.99] + self::position(0.83, 19),
            ['position' => 2, 'invoicePosition' => 7, 'amount' => 0.50] + self::position(0.42, 19),
        ], amountCents: 149, storedPositions: true), self::settings('SKR03'));

        static::assertSame([], $result->errors);
        static::assertSame([[1, 4, 2.0, 83, 16, 99], [2, 7, 1.0, 42, 8, 50]], array_map(
            static fn (array $position): array => [$position['position'], $position['invoicePosition'], $position['quantity'], abs($position['net']), abs($position['tax']), abs($position['gross'])],
            $result->positions
        ));
    }

    /**
     * Goods and discounts that (nearly) cancel each other out: the share of the net amounts says nothing about the tax
     * then, every position gets the tax of its own amount.
     */
    public function testGoodsAndDiscountsThatCancelEachOtherOut(): void
    {
        $zero = $this->build(self::document(positions: [self::position(60.0, 19), self::position(40.0, 19), self::position(-100.0, 19, modus: 2, code: 'ALLES')], amountCents: 0), self::settings('SKR03'));
        static::assertSame([], $zero->errors);
        static::assertSame([['7140', 'S', '8400', ''], ['4760', 'S', '8400', ''], ['11900', 'H', '8790', '']], self::rows($zero));

        // Net 0,10, tax 0,02: by share the goods would get 20,00 tax instead of 19,00
        $nearly = $this->build(self::document(positions: [self::position(100.0, 19), self::position(-99.9, 19, modus: 2, code: 'FAST')], amountCents: 12), self::settings('SKR03'));
        static::assertSame([], $nearly->errors);
        static::assertSame([['11900', 'S', '8400', ''], ['11888', 'H', '8790', '']], self::rows($nearly));
    }

    /**
     * One booking per position against the sums per account the export had before ({@see SummedBookings}): the same
     * amounts per document, account and rate, for all kinds of documents.
     */
    public function testSumsPerAccountStayTheSame(): void
    {
        mt_srand(20270101);
        $reference = new SummedBookings();
        $taxSettings = new EInvoiceSettings(sellerCountry: 'DE');
        $settings = [
            self::settings('SKR03', ['multiPurposeVouchers' => ['GESCHENK']]),
            // Discounts on the revenue account, credit notes on accounts of their own
            DatevSettings::fromStored(['accounts' => array_filter(self::settings('SKR04')->accounts, static fn (string $slot): bool => !str_starts_with($slot, 'discount.'), \ARRAY_FILTER_USE_KEY), 'creditNotes' => DatevSettings::CREDIT_NOTES_REDUCTION] + self::settings('SKR04')->toArray()),
        ];
        // billing country, tax-free, rates, currency, factor
        $kinds = [
            'domestic' => ['DE', false, [19.0, 7.0], 'EUR', 1.0],
            'oss' => ['FR', false, [20.0, 5.5], 'EUR', 1.0],
            'intra-community' => ['FR', true, [0.0], 'EUR', 1.0],
            'export' => ['CH', true, [0.0], 'CHF', 1.07],
            'foreign currency' => ['DE', false, [19.0, 7.0], 'CZK', 24.685],
        ];
        $compared = 0;
        foreach ($kinds as $kind => [$country, $taxFree, $rates, $currency, $factor]) {
            for ($i = 0; $i < 400; ++$i) {
                // Small amounts on an account of their own have no base amount in EUR (an error, as before)
                $positions = [self::position(10.0, $rates[0])];
                foreach ($rates as $rate) {
                    $goods = 1000;
                    $positions[] = self::position(10.0, $rate);
                    for ($n = mt_rand(1, 6); $n > 0; --$n) {
                        $net = mt_rand(1, mt_rand(0, 1) === 1 ? 300 : 90000);
                        $goods += $net;
                        $positions[] = self::position($net / 100, $rate, modus: mt_rand(0, 4) === 0 ? 4 : 0);
                    }
                    $positions[] = self::position(mt_rand(0, 900) / 100, $rate, modus: 1, shipping: true);
                    for ($n = mt_rand(0, 2); $n > 0; --$n) {
                        $positions[] = self::position(-mt_rand(100, intdiv($goods, 4)) / 100, $rate, modus: mt_rand(2, 3), code: 'RABATT');
                    }
                }
                if (mt_rand(0, 3) === 0) {
                    $positions[] = self::position(-5.0, 0, modus: 2, code: 'GESCHENK');
                }
                shuffle($positions);
                $type = DatevDocument::TYPES[$i % 3];
                $sum = 0;
                foreach ($rates as $rate) {
                    $net = (int) round(array_sum(array_column(array_filter($positions, static fn (array $position): bool => (float) $position['tax'] === $rate), 'amount_netto')) * 100);
                    $sum += $net + (int) Rounding::round($net * $rate / 100);
                }
                $sum -= $rates !== [0.0] && array_filter($positions, static fn (array $position): bool => $position['articleordernumber'] === 'GESCHENK') !== [] ? 500 : 0;
                // Every second document with a rounding difference, if it is worth a cent in EUR
                $document = self::document($type, $positions, $sum + ($factor < 2 ? $i % 2 : 0) * mt_rand(-3, 3), $country, $country, 'FR12345678901', $taxFree, $currency, $factor);
                $result = $this->build($document, $settings[$i % 2], ['FR']);
                static::assertSame([], $result->errors, $kind . ' ' . $i);

                $booked = array_values(array_filter($result->positions, static fn (array $position): bool => $position['booked']));
                static::assertCount(\count($result->bookings), $booked);
                $sums = [];
                foreach ($result->bookings as $index => $booking) {
                    $detail = $result->details[$index];
                    $key = SummedBookings::key($booking->contraAccount, $booking->taxKey, $detail['case'], $detail['case'] === 'oss' ? $booking->euCountryVatId : '', $detail['rate']);
                    $sign = ($booking->debitCredit === Booking::DEBIT) !== $document->isCredit() ? 1 : -1;
                    $sums[$key] ??= ['gross' => 0, 'net' => 0, 'tax' => 0, 'base' => 0];
                    $sums[$key]['gross'] += $sign * $booking->amountCents;
                    $sums[$key]['net'] += $booked[$index]['net'];
                    $sums[$key]['tax'] += $booked[$index]['tax'];
                    $sums[$key]['base'] += $sign * ($booking->baseAmountCents ?? $booking->amountCents);
                    static::assertSame($sign * $booking->amountCents, $booked[$index]['gross']);
                }
                $expected = $reference->of($document, $settings[$i % 2], $taxSettings, ['FR']);
                ksort($expected);
                ksort($sums);
                static::assertSame($expected, $sums, $kind . ' ' . $i);
                ++$compared;
            }
        }
        static::assertSame(2000, $compared);
    }

    public function testSmallPositionsInForeignCurrencyKeepABaseAmount(): void
    {
        // 0,10 CZK are 0,004 EUR; DATEV needs a base amount above 0, the sum stays 40,51 EUR
        $result = $this->build(self::document(currency: 'CZK', factor: 24.69, taxFree: true, billing: 'CH', shipping: 'CH', positions: [
            self::position(0.1, 0), self::position(1000.0, 0), self::position(0.1, 0),
        ], amountCents: 100020), self::settings('SKR03'));

        static::assertSame([], $result->errors);
        static::assertSame([1, 4049, 1], array_map(static fn (Booking $booking): ?int => $booking->baseAmountCents, $result->bookings));
    }

    public function testApportionAddsUpToTheTotal(): void
    {
        static::assertSame([7, 6, 6], DocumentBookingBuilder::apportion(19, [6.333333, 6.333333, 6.333333]));
        static::assertSame([-7, 20], DocumentBookingBuilder::apportion(13, [-6.6, 19.6]));
        static::assertSame([1, 1, 3], DocumentBookingBuilder::apportion(5, [1.0, 1.0, 4.0]), 'Too much: from the largest');
        static::assertSame([0, 0], DocumentBookingBuilder::apportion(0, [0.0, 0.0]));
        static::assertSame([], DocumentBookingBuilder::apportion(0, []));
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
