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

namespace Shopware\Tests\Unit\Components\Order;

use Nuevo5\Components\Order\DividedPrices;
use Nuevo5\Components\Order\ShippingTaxCalculator;
use Nuevo5\Components\Order\ShippingTaxes;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Cart\ProportionalTaxCalculator;
use Shopware\Components\Cart\Struct\Price;

class ShippingTaxCalculatorTest extends TestCase
{
    private ShippingTaxCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new ShippingTaxCalculator(new ProportionalTaxCalculator());
    }

    public function testDividesByTheNetValueOfTheProducts(): void
    {
        $taxes = $this->calculator->divide(4.9, [self::net(100.0, 19.0), self::net(50.0, 7.0)], 19.0);

        static::assertSame([
            ['taxRate' => 7.0, 'gross' => 1.63, 'net' => 1.52, 'tax' => 0.11],
            ['taxRate' => 19.0, 'gross' => 3.27, 'net' => 2.75, 'tax' => 0.52],
        ], $taxes->lines());
        static::assertSame([4.9, 4.27], [$taxes->gross(), $taxes->net()]);
        static::assertTrue($taxes->isDivided());
        static::assertTrue($taxes->followsProducts);
    }

    public function testLinesAlwaysAddUpToTheShippingCosts(): void
    {
        $products = [self::net(33.33, 19.0), self::net(12.07, 7.0), self::net(5.5, 5.5)];
        for ($cents = 1; $cents <= 1500; $cents += 3) {
            $taxes = $this->calculator->divide($cents / 100, $products, 19.0);
            static::assertSame($cents, (int) round($taxes->gross() * 100));
            static::assertCount(3, $taxes->lines);
            foreach ($taxes->lines as $line) {
                static::assertEqualsWithDelta($line->gross, $line->net + $line->tax, 0.0001);
                static::assertSame(round($line->gross / (100 + $line->taxRate) * 100, 2), $line->net);
            }
        }
    }

    public function testOneTaxRateOfTheProducts(): void
    {
        $taxes = $this->calculator->divide(4.9, [self::net(10.0, 7.0), self::net(5.0, 7.0)], 19.0);

        static::assertSame([['taxRate' => 7.0, 'gross' => 4.9, 'net' => 4.58, 'tax' => 0.32]], $taxes->lines());
        static::assertTrue($taxes->followsProducts);
        static::assertSame(19.0, $this->calculator->divide(4.9, [], 19.0)->lines[0]->taxRate, 'without taxed products');
    }

    public function testFreeShippingAndProductsWithoutPrice(): void
    {
        $free = $this->calculator->divide(0.0, [self::net(10.0, 7.0), self::net(5.0, 19.0)], 19.0);
        static::assertSame([0.0, 0.0, true], [$free->gross(), $free->net(), $free->isDivided()]);

        $gifts = $this->calculator->divide(4.9, [self::net(0.0, 7.0), self::net(0.0, 19.0)], 7.0);
        static::assertSame([['taxRate' => 19.0, 'gross' => 4.9, 'net' => 4.12, 'tax' => 0.78]], $gifts->lines());
    }

    public function testNegativeProductsGiveNoNegativeShares(): void
    {
        foreach ([-10.0, -54.0, -1000.0] as $credit) {
            $taxes = $this->calculator->divide(4.99, [self::net(50.0, 7.0), self::net($credit, 19.0)], 19.0);
            static::assertSame([['taxRate' => 7.0, 'gross' => 4.99, 'net' => 4.66, 'tax' => 0.33]], $taxes->lines());
            static::assertTrue($taxes->followsProducts);
        }

        // less than the products of the same rate: only their share gets smaller
        $less = $this->calculator->divide(10.0, [self::net(50.0, 7.0), self::net(60.0, 19.0), self::net(-10.0, 19.0)], 19.0);
        static::assertSame([5.0, 5.0], array_column($less->lines(), 'gross'));

        // the other rates are divided as without it
        $others = $this->calculator->divide(4.9, [self::net(100.0, 19.0), self::net(50.0, 7.0), self::net(-20.0, 0.0)], 19.0);
        static::assertSame([1.63, 3.27], array_column($others->lines(), 'gross'));

        // nothing positive, only credits
        $credits = $this->calculator->divide(10.0, [self::net(-50.0, 7.0), self::net(-50.0, 19.0)], 19.0);
        static::assertSame([5.0, 5.0], array_column($credits->lines(), 'gross'));
    }

    public function testNetAmountIsKeptIfItFitsToTheRate(): void
    {
        static::assertSame(4.11, $this->calculator->single(4.9, 19.0, 4.11)->net());
        static::assertSame(4.12, $this->calculator->single(4.9, 19.0, 4.9)->net());
        static::assertSame([['taxRate' => 0.0, 'gross' => 4.12, 'net' => 4.12, 'tax' => 0.0]], $this->calculator->taxFree(4.12)->lines());
    }

    public function testRateFromTheAmountsOfAnotherSystem(): void
    {
        $products = [self::net(100.0, 19.0), self::net(50.0, 7.0)];

        static::assertSame(19.0, $this->calculator->fromAmounts(4.9, 4.12, $products, [])?->lines[0]->taxRate);
        static::assertSame(7.0, $this->calculator->fromAmounts(4.9, 4.58, $products, [])?->lines[0]->taxRate);
        static::assertTrue($this->calculator->fromAmounts(4.9, 4.27, $products, [])?->isDivided());
        static::assertSame(20.0, $this->calculator->fromAmounts(12.0, 10.0, $products, [7.0, 19.0, 20.0])?->lines[0]->taxRate);
        static::assertSame(0.0, $this->calculator->fromAmounts(4.9, 4.9, $products, [19.0])?->lines[0]->taxRate);
        static::assertNull($this->calculator->fromAmounts(4.9, 2.0, $products, [7.0, 19.0]), 'nothing is guessed');
    }

    public function testLinesCountOnlyForTheirShippingCosts(): void
    {
        $divided = $this->calculator->divide(4.9, [self::net(100.0, 19.0), self::net(50.0, 7.0)], 19.0);
        $order = ['invoice_shipping' => '4.9', 'invoice_shipping_tax_rate' => '0', 'taxfree' => '0', 'is_proportional_calculation' => '1'];
        static::assertTrue($divided->belongsTo($order));
        static::assertFalse($divided->belongsTo(['invoice_shipping' => '5.9'] + $order));
        static::assertFalse($divided->belongsTo(['taxfree' => '1'] + $order));
        static::assertFalse($divided->belongsTo(['is_proportional_calculation' => '0', 'invoice_shipping_tax_rate' => '19'] + $order));

        $single = $this->calculator->single(4.9, 19.0);
        $order = ['invoice_shipping' => 4.9, 'invoice_shipping_tax_rate' => 19.0, 'taxfree' => 0, 'is_proportional_calculation' => 0];
        static::assertTrue($single->belongsTo($order));
        static::assertTrue($single->belongsTo(['invoice_shipping_tax_rate' => null] + $order));
        static::assertFalse($single->belongsTo(['invoice_shipping_tax_rate' => 7.0] + $order));
        static::assertTrue($this->calculator->taxFree(4.9)->belongsTo(['taxfree' => 1] + $order));
    }

    public function testSurvivesTheStoredCart(): void
    {
        $taxes = $this->calculator->divide(4.9, [self::net(100.0, 19.0), self::net(50.0, 7.0)], 19.0);

        static::assertEquals($taxes, ShippingTaxes::fromArray(json_decode((string) json_encode($taxes->toArray()), true)));
        static::assertNull(ShippingTaxes::fromArray(null));
        static::assertNull(ShippingTaxes::fromArray(['lines' => [[]]]));
        static::assertNull(ShippingTaxes::fromArray(['lines' => []]));
    }

    public function testSharesOfAVoucherAddUp(): void
    {
        $products = [self::net(100.0, 19.0), self::net(100.0, 7.0)];
        $shares = DividedPrices::inCents((new ProportionalTaxCalculator())->calculate(-5.01, $products, false), -5.01, false);

        static::assertEquals([-2.51, -2.5], array_map(static fn (Price $price): float => $price->getPrice(), $shares));
        static::assertEqualsWithDelta(-2.51 / 1.19, $shares[0]->getNetPrice(), 0.000001);

        $net = DividedPrices::inCents((new ProportionalTaxCalculator())->calculate(-5.01, $products, true), -5.01, true);
        static::assertEquals([-2.11, -2.34], array_map(static fn (Price $price): float => $price->getPrice(), $net));
    }

    private static function net(float $net, float $taxRate): Price
    {
        return new Price($net * (100 + $taxRate) / 100, $net, $taxRate, null);
    }
}
