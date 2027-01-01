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

namespace Shopware\Tests\Unit\Components\Document;

use Nuevo5\Components\Document\CorrectionCalculator;
use Nuevo5\Components\Document\CorrectionException;
use Nuevo5\Components\Document\DocumentContent;
use Nuevo5\Components\Document\DocumentPosition;
use PHPUnit\Framework\TestCase;

/**
 * Parts of an invoice: amounts, limits, and that all parts together are the invoice.
 */
class CorrectionCalculatorTest extends TestCase
{
    public function testThreePartsAddUpToTheInvoice(): void
    {
        $invoice = self::invoice();
        static::assertSame([7627, 6611], [$invoice->sum(false), $invoice->sum(true)]);

        $first = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, []), [1 => 1], []);
        static::assertSame([[1, 1, 1999], [3, 1, -246]], self::gross($first));
        static::assertSame([1753, 1473], [$first->sum(false), $first->sum(true)]);
        static::assertSame([['rate' => 19.0, 'net' => 1473, 'tax' => 280]], $first->taxes());

        $second = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, [$first]), [2 => 2], []);
        static::assertSame([[2, 2, 2140], [3, 1, -263]], self::gross($second));
        static::assertSame([1877, 1779], [$second->sum(false), $second->sum(true)]);
        static::assertSame([['rate' => 7.0, 'net' => 2000, 'tax' => 140], ['rate' => 19.0, 'net' => -221, 'tax' => -42]], $second->taxes());

        $left = CorrectionCalculator::left($invoice, [$first, $second]);
        $third = CorrectionCalculator::everything($invoice, $left);
        static::assertSame([[1, 2, 3998], [3, 1, -491], [4, 1, 490]], self::gross($third));
        static::assertSame([3997, 3359], [$third->sum(false), $third->sum(true)]);
        static::assertSame([['rate' => 19.0, 'net' => 3359, 'tax' => 638]], $third->taxes());

        $this->assertReason(CorrectionException::NOTHING_LEFT, static fn () => CorrectionCalculator::everything($invoice, CorrectionCalculator::left($invoice, [$first, $second, $third])));
    }

    public function testShippingCostsStayUnlessTheyAreEntered(): void
    {
        $invoice = self::invoice();
        $left = CorrectionCalculator::left($invoice, []);
        $goods = CorrectionCalculator::part($invoice, $left, [1 => 3, 2 => 2], []);
        // With the last goods comes the whole voucher
        static::assertSame([[1, 3, 5997], [2, 2, 2140], [3, 1, -1000]], self::gross($goods));
        $rest = CorrectionCalculator::everything($invoice, CorrectionCalculator::left($invoice, [$goods]));
        static::assertSame([[4, 1, 490]], self::gross($rest));

        $part = CorrectionCalculator::part($invoice, $left, [], [3 => 0, 4 => 245]);
        static::assertSame([[4, 1, 245]], self::gross($part));
        static::assertSame(206, $part->sum(true));
    }

    public function testLimits(): void
    {
        $invoice = self::invoice();
        $first = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, []), [1 => 2], []);
        $left = CorrectionCalculator::left($invoice, [$first]);
        foreach ([
            [[1 => 2], []],
            [[1 => -1], []],
            [[9 => 1], []],
            [[3 => 1], []],
            [[], [1 => 100]],
            [[1 => 1], [4 => 491]],
            [[1 => 1], [4 => -1]],
            [[1 => 1], [3 => 1]],
            [[1 => 1], [3 => -1001]],
            // Without the voucher more would be returned than is left to pay
            [[1 => 1, 2 => 2], [3 => 0, 4 => 490]],
        ] as [$quantities, $amounts]) {
            $this->assertReason(CorrectionException::EXCEEDS, static fn () => CorrectionCalculator::part($invoice, $left, $quantities, $amounts));
        }
        $this->assertReason(CorrectionException::NOT_POSITIVE, static fn () => CorrectionCalculator::part($invoice, $left, [], []));
        $this->assertReason(CorrectionException::NOT_POSITIVE, static fn () => CorrectionCalculator::part($invoice, $left, [], [3 => -100]));
    }

    public function testThePositionsOfADocumentAreCheckedOnceMore(): void
    {
        $invoice = self::invoice();
        $left = CorrectionCalculator::left($invoice, []);
        $position = $invoice->positions[0];
        $twice = $invoice->withPositions([$position->part(1, 2, 3359, 3998), $position->part(2, 2, 3359, 3998)]);
        $this->assertReason(CorrectionException::EXCEEDS, static fn () => CorrectionCalculator::assertWithin($invoice, $left, $twice));
        $unknown = $invoice->withPositions([$position]);
        $this->assertReason(CorrectionException::EXCEEDS, static fn () => CorrectionCalculator::assertWithin($invoice, $left, $unknown));
        CorrectionCalculator::assertWithin($invoice, $left, CorrectionCalculator::whole($invoice));
    }

    public function testProportionalDiscountFollowsTheGoodsOfItsRate(): void
    {
        $invoice = new DocumentContent([
            self::position(1, DocumentPosition::PRODUCT, 2, 2000, 19.0),
            self::position(2, DocumentPosition::PRODUCT, 1, 1000, 7.0),
            self::position(3, DocumentPosition::DISCOUNT, 1, -200, 19.0),
            self::position(4, DocumentPosition::DISCOUNT, 1, -100, 7.0),
        ], proportionalTax: true);
        $part = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, []), [1 => 1], []);
        static::assertSame([[1, 1, 1000], [3, 1, -100]], self::gross($part));
    }

    /**
     * 4 x 46.02 at 7 % and 2 x 16.81 at 0 %, voucher of 206.82 at 0 %: 33.62 of goods at 0 % cannot carry it, so it
     * follows all goods. Without that, the proposal for goods at 7 % would be 0.00 and more than is left to pay.
     */
    public function testDiscountLargerThanTheGoodsOfItsRateFollowsAllGoods(): void
    {
        $invoice = new DocumentContent([
            self::position(1, DocumentPosition::PRODUCT, 4, 18408, 7.0),
            self::position(2, DocumentPosition::PRODUCT, 2, 3362, 0.0),
            self::position(3, DocumentPosition::DISCOUNT, 1, -20682, 0.0),
            self::position(4, DocumentPosition::SURCHARGE, 1, 200, 7.0),
        ], proportionalTax: true);
        $first = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, []), [1 => 3], []);
        // 206.82 x 138.06 / 217.70; the surcharge still follows the goods of its rate
        static::assertSame([[1, 3, 13806], [3, 1, -13116], [4, 1, 150]], self::gross($first));
        $second = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, [$first]), [2 => 2], []);
        static::assertSame([[2, 2, 3362], [3, 1, -3194]], self::gross($second));
        $third = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, [$first, $second]), [1 => 1], []);
        static::assertSame([[1, 1, 4602], [3, 1, -4372], [4, 1, 50]], self::gross($third));
        static::assertSame($invoice->sum(false), $first->sum(false) + $second->sum(false) + $third->sum(false));
    }

    public function testNetAndTaxFreeOrders(): void
    {
        $net = new DocumentContent([
            self::position(1, DocumentPosition::PRODUCT, 3, 1190, 19.0),
            self::position(2, DocumentPosition::SURCHARGE, 1, 595, 19.0),
        ], netPrices: true);
        $part = CorrectionCalculator::part($net, CorrectionCalculator::left($net, []), [1 => 1], [2 => 250]);
        static::assertSame(333 + 250, $part->sum(true));
        static::assertSame(397 + 298, $part->sum(false));

        $taxFree = new DocumentContent([
            new DocumentPosition(1, 1, null, DocumentPosition::PRODUCT, 0, 'SW1', 'A', 3, 3.3333, 3.3333, 1000, 1000, 0.0, 1),
        ], amountIsNet: true, taxFree: true);
        $part = CorrectionCalculator::part($taxFree, CorrectionCalculator::left($taxFree, []), [1 => 2], []);
        static::assertSame([667, 667, 667], [$part->sum(true), $part->sum(false), $part->totalCents()]);
    }

    /**
     * 3 x 39.97 at 19 % with a voucher of 110.00 without tax: 9.91 to pay, but -9.24 net. Only the amount to pay limits the
     * corrections.
     */
    public function testLargeVoucherWithoutTax(): void
    {
        $invoice = new DocumentContent([
            self::position(1, DocumentPosition::PRODUCT, 3, 11991, 19.0),
            self::position(2, DocumentPosition::DISCOUNT, 1, -11000, 0.0),
        ]);
        static::assertSame([991, -924], [$invoice->sum(false), $invoice->sum(true)]);
        $first = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, []), [1 => 1], []);
        static::assertSame([[1, 1, 3997], [2, 1, -3667]], self::gross($first));
        $second = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, [$first]), [1 => 1], []);
        $third = CorrectionCalculator::everything($invoice, CorrectionCalculator::left($invoice, [$first, $second]));
        static::assertSame(991, $first->sum(false) + $second->sum(false) + $third->sum(false));
        static::assertSame(-924, $first->sum(true) + $second->sum(true) + $third->sum(true));

        $left = CorrectionCalculator::left($invoice, [$first]);
        // Without its share of the voucher it would be more than is left to pay
        $this->assertReason(CorrectionException::EXCEEDS, static fn () => CorrectionCalculator::part($invoice, $left, [1 => 1], [2 => 0]));
        $this->assertReason(CorrectionException::NOTHING_LEFT, static fn () => CorrectionCalculator::everything($invoice, CorrectionCalculator::left($invoice, [$first, $second, $third])));
    }

    public function testGoodsWithoutPriceCount(): void
    {
        $invoice = new DocumentContent([
            self::position(1, DocumentPosition::PRODUCT, 1, 1000, 19.0),
            self::position(2, DocumentPosition::PRODUCT, 2, 0, 19.0),
        ]);
        $part = CorrectionCalculator::part($invoice, CorrectionCalculator::left($invoice, []), [1 => 1, 2 => 1], []);
        static::assertSame([[1, 1, 1000], [2, 1, 0]], self::gross($part));
        static::assertSame(1, CorrectionCalculator::left($invoice, [$part])[2]['quantity']);
    }

    public function testRandomPartsAlwaysAddUp(): void
    {
        mt_srand(3390);
        for ($case = 0; $case < 1000; ++$case) {
            $invoice = self::random();
            if ($invoice->totalCents() <= 0) {
                continue;
            }
            $corrections = [];
            for ($step = 0; $step < 4; ++$step) {
                $left = CorrectionCalculator::left($invoice, $corrections);
                $quantities = [];
                foreach ($invoice->positions as $position) {
                    if ($position->isProduct()) {
                        $quantities[$position->position] = mt_rand(0, $left[$position->position]['quantity']);
                    }
                }
                try {
                    $corrections[] = CorrectionCalculator::part($invoice, $left, $quantities, []);
                } catch (CorrectionException $exception) {
                    static::assertContains($exception->reason, [CorrectionException::NOT_POSITIVE, CorrectionException::NOTHING_LEFT, CorrectionException::EXCEEDS]);
                }
            }
            try {
                $corrections[] = CorrectionCalculator::everything($invoice, CorrectionCalculator::left($invoice, $corrections));
            } catch (CorrectionException $exception) {
                static::assertSame(CorrectionException::NOTHING_LEFT, $exception->reason);
            }
            $sums = CorrectionCalculator::sum(CorrectionCalculator::left($invoice, $corrections));
            static::assertSame(0, $sums[$invoice->totalKey()], 'case ' . $case);
            static::assertSame($invoice->sum(false), $sums['gross'] + array_sum(array_map(static fn (DocumentContent $part): int => $part->sum(false), $corrections)));
            static::assertSame($invoice->sum(true), $sums['net'] + array_sum(array_map(static fn (DocumentContent $part): int => $part->sum(true), $corrections)));
        }
    }

    private static function invoice(): DocumentContent
    {
        return new DocumentContent([
            new DocumentPosition(1, 11, null, DocumentPosition::PRODUCT, 0, 'SW-A', 'A', 3, 16.798319, 19.99, 5039, 5997, 19.0, 1),
            new DocumentPosition(2, 12, null, DocumentPosition::PRODUCT, 0, 'SW-B', 'B', 2, 10.0, 10.7, 2000, 2140, 7.0, 4),
            new DocumentPosition(3, 13, null, DocumentPosition::DISCOUNT, 2, 'CODE', 'Gutschein', 1, -8.4, -10.0, -840, -1000, 19.0, 1),
            new DocumentPosition(4, null, null, DocumentPosition::SHIPPING, 1, '', 'Versandkosten', 1, 4.12, 4.9, 412, 490, 19.0, 0),
        ]);
    }

    private static function position(int $number, string $kind, int $quantity, int $gross, float $rate): DocumentPosition
    {
        $net = (int) round($gross / (1 + $rate / 100));

        return new DocumentPosition($number, $number + 100, null, $kind, 0, 'N' . $number, 'P', $quantity, $net / 100 / $quantity, $gross / 100 / $quantity, $net, $gross, $rate, 1);
    }

    private static function random(): DocumentContent
    {
        $positions = [];
        for ($i = mt_rand(1, 5); $i > 0; --$i) {
            $positions[] = self::position(\count($positions) + 1, DocumentPosition::PRODUCT, mt_rand(1, 9), mt_rand(0, 30000), [19.0, 7.0, 0.0][mt_rand(0, 2)]);
        }
        $value = array_sum(array_map(static fn (DocumentPosition $position): int => $position->grossCents, $positions));
        if (mt_rand(0, 1) === 1) {
            $positions[] = self::position(\count($positions) + 1, DocumentPosition::DISCOUNT, 1, -mt_rand(0, $value), [19.0, 0.0][mt_rand(0, 1)]);
        }
        if (mt_rand(0, 2) === 0) {
            $positions[] = self::position(\count($positions) + 1, DocumentPosition::SURCHARGE, 1, mt_rand(1, 999), 19.0);
        }
        if (mt_rand(0, 1) === 1) {
            $positions[] = self::position(\count($positions) + 1, DocumentPosition::SHIPPING, 1, mt_rand(1, 2000), 19.0);
        }

        return new DocumentContent($positions, netPrices: mt_rand(0, 1) === 1, proportionalTax: mt_rand(0, 1) === 1);
    }

    /**
     * @return list<array{int|null, int, int}>
     */
    private static function gross(DocumentContent $content): array
    {
        return array_map(static fn (DocumentPosition $position): array => [$position->invoicePosition, $position->quantity, $position->grossCents], $content->positions);
    }

    /**
     * @param callable(): mixed $work
     */
    private function assertReason(string $reason, callable $work): void
    {
        try {
            $work();
        } catch (CorrectionException $exception) {
            static::assertSame($reason, $exception->reason);

            return;
        }
        static::fail('Expected: ' . $reason);
    }
}
