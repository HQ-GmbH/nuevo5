<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components\Cart;

use Enlight_Components_Test_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Shopware\Components\Cart\ProportionalTaxCalculatorInterface;
use Shopware\Components\Cart\Struct\Price;

#[Group('Basket')]
class ProportionalTaxCalculatorTest extends Enlight_Components_Test_TestCase
{
    /**
     * @var ProportionalTaxCalculatorInterface
     */
    private $taxCalculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->taxCalculator = Shopware()->Container()->get('shopware.cart.proportional_tax_calculator');
    }

    public function testDifferentTaxes(): void
    {
        $basket = [
            new Price(30, 25.21, 19, 4.79),
            new Price(30, 28.04, 7, 1.96),
        ];

        static::assertTrue($this->taxCalculator->hasDifferentTaxes($basket));
    }

    public function testDifferentTaxesWithOneTax(): void
    {
        $basket = [
            new Price(30, 25.21, 19, 4.79),
        ];

        static::assertFalse($this->taxCalculator->hasDifferentTaxes($basket));
    }

    public function testNothingIsLostWithoutTaxOrValue(): void
    {
        $sum = fn (array $prices): float => array_sum(array_map(static fn (Price $price): float => $price->getPrice(), $this->taxCalculator->calculate(5, $prices, false)));

        static::assertEqualsWithDelta(5.0, $sum([new Price(30, 30, 0, 0)]), 0.001, 'products without tax');
        static::assertEqualsWithDelta(5.0, $sum([new Price(30, 30, 0, 0), new Price(30, 25.21, 19, 4.79)]), 0.001, 'with and without tax');
        static::assertEqualsWithDelta(5.0, $sum([]), 0.001);

        $free = $this->taxCalculator->calculate(5, [new Price(0, 0, 7, 0), new Price(0, 0, 19, 0)], false);
        static::assertCount(1, $free);
        static::assertEqualsWithDelta([5.0, 19.0], [$free[0]->getPrice(), $free[0]->getTaxRate()], 0.001, 'free products: the highest rate');
    }

    public function testAbsoluteCalculationWithOneTax(): void
    {
        $basket = [
            new Price(30, 25.21, 19, 4.79),
        ];

        $calculatedProportional = $this->taxCalculator->calculate(10, $basket, false);

        static::assertCount(1, $calculatedProportional);

        static::assertEquals(10, $calculatedProportional[0]->getPrice());
        static::assertEquals(8.403361344537815, $calculatedProportional[0]->getNetPrice());
        static::assertEquals(19, $calculatedProportional[0]->getTaxRate());
        static::assertEquals(1.596638655462185, $calculatedProportional[0]->getTax());
    }

    public function testAbsoluteCalculation(): void
    {
        $basket = [
            new Price(30, 25.21, 19, 4.79),
            new Price(30, 28.04, 7, 1.96),
        ];

        $calculatedProportional = $this->taxCalculator->calculate(10, $basket, false);

        static::assertCount(2, $calculatedProportional);

        // net amounts in proportion to 25.21 and 28.04, the tax comes on top
        $total = 10 / (25.21 * 1.19 + 28.04 * 1.07);
        foreach ([[19, 25.21], [7, 28.04]] as $index => [$rate, $productsNet]) {
            $net = $total * $productsNet;
            static::assertEquals($rate, $calculatedProportional[$index]->getTaxRate());
            static::assertEqualsWithDelta($net, $calculatedProportional[$index]->getNetPrice(), 1e-9);
            static::assertEqualsWithDelta($net * $rate / 100, $calculatedProportional[$index]->getTax(), 1e-9);
            static::assertEqualsWithDelta($net * (100 + $rate) / 100, $calculatedProportional[$index]->getPrice(), 1e-9);
        }
        static::assertEqualsWithDelta(10.0, $this->sum($calculatedProportional), 1e-9);
    }

    /**
     * @return iterable<string, array{list<array{float, float}>, list<float>, list<float>}>
     */
    public static function divisions(): iterable
    {
        // net value and tax rate of the products, expected tax rates, expected net shares of 100 net
        yield 'only 0 %' => [[[30.0, 0.0]], [0.0], [100.0]];
        yield '0 and 19 %' => [[[25.0, 0.0], [75.0, 19.0]], [0.0, 19.0], [25.0, 75.0]];
        yield 'free products' => [[[0.0, 7.0], [0.0, 19.0]], [19.0], [100.0]];
        yield 'no products' => [[], [0.0], [100.0]];
        yield 'credit smaller than the products of its rate' => [[[50.0, 7.0], [60.0, 19.0], [-10.0, 19.0]], [7.0, 19.0], [50.0, 50.0]];
        yield 'credit with its own rate' => [[[100.0, 7.0], [-99.0, 19.0]], [7.0], [100.0]];
        yield 'only credits' => [[[-50.0, 7.0], [-50.0, 19.0]], [7.0, 19.0], [50.0, 50.0]];
    }

    /**
     * @param list<array{float, float}> $products
     * @param list<float>               $rates
     * @param list<float>               $netShares
     */
    #[DataProvider('divisions')]
    public function testSharesAddUpAndFollowTheNetValues(array $products, array $rates, array $netShares): void
    {
        $prices = array_map(static fn (array $product): Price => new Price($product[0] * (100 + $product[1]) / 100, $product[0], $product[1], null), $products);
        foreach ([8.9, -5.0, 0.01] as $amount) {
            foreach ([false, true] as $isNetPrice) {
                $shares = $this->taxCalculator->calculate($amount, $prices, $isNetPrice);
                static::assertEquals($rates, array_map(static fn (Price $price): float => $price->getTaxRate(), $shares));
                static::assertEqualsWithDelta($amount, $this->sum($shares), 1e-9);
                $net = array_sum(array_map(static fn (Price $price): float => $price->getNetPrice(), $shares));
                foreach ($shares as $index => $share) {
                    static::assertEqualsWithDelta($netShares[$index], $share->getNetPrice() / $net * 100, 1e-6);
                    static::assertEqualsWithDelta($share->getNetPrice() * $share->getTaxRate() / 100, $share->getTax(), 1e-9);
                }
            }
        }
    }

    public function testPercentCalculationWithOneTax(): void
    {
        $basket = [
            new Price(30, 25.21, 19, 4.79),
        ];

        $calculatedProportional = $this->taxCalculator->recalculatePercentageDiscount(10, $basket, false);

        static::assertCount(1, $calculatedProportional);

        static::assertEquals(3, $calculatedProportional['1f0e3dad99908345f7439f8ffabdffc4']->getPrice());
        static::assertEquals(2.5210084033613445, $calculatedProportional['1f0e3dad99908345f7439f8ffabdffc4']->getNetPrice());
        static::assertEquals(19, $calculatedProportional['1f0e3dad99908345f7439f8ffabdffc4']->getTaxRate());
    }

    public function testPercentCalculation(): void
    {
        $basket = [
            new Price(30, 25.21, 19, 4.79),
            new Price(30, 28.04, 7, 1.96),
        ];

        $calculatedProportional = $this->taxCalculator->recalculatePercentageDiscount(10, $basket, false);

        static::assertCount(2, $calculatedProportional);

        static::assertEquals(3, $calculatedProportional['1f0e3dad99908345f7439f8ffabdffc4']->getPrice());
        static::assertEquals(2.5210084033613445, $calculatedProportional['1f0e3dad99908345f7439f8ffabdffc4']->getNetPrice());
        static::assertEquals(19, $calculatedProportional['1f0e3dad99908345f7439f8ffabdffc4']->getTaxRate());

        static::assertEquals(3, $calculatedProportional['8f14e45fceea167a5a36dedd4bea2543']->getPrice());
        static::assertEquals(2.803738317757009, $calculatedProportional['8f14e45fceea167a5a36dedd4bea2543']->getNetPrice());
        static::assertEquals(7, $calculatedProportional['8f14e45fceea167a5a36dedd4bea2543']->getTaxRate());
    }

    public function testNetAbsoluteCalculation(): void
    {
        $basket = [
            new Price(30, 25.21, 19, 4.79),
            new Price(30, 28.04, 7, 1.96),
        ];

        $calculatedProportional = $this->taxCalculator->calculate(10, $basket, true);

        static::assertCount(2, $calculatedProportional);

        foreach ($calculatedProportional as $item) {
            static::assertEquals($item->getPrice(), $item->getNetPrice());
        }
        // the amount is net: it is divided completely
        static::assertEqualsWithDelta(10.0, $this->sum($calculatedProportional), 1e-9);
        static::assertEqualsWithDelta(10 * 25.21 / 53.25, $calculatedProportional[0]->getNetPrice(), 1e-9);
    }

    public function testNetPercentCalculation(): void
    {
        $basket = [
            new Price(30, 25.21, 19, 4.79),
            new Price(30, 28.04, 7, 1.96),
        ];

        $calculatedProportional = $this->taxCalculator->recalculatePercentageDiscount(10, $basket, true);

        static::assertCount(2, $calculatedProportional);

        foreach ($calculatedProportional as $item) {
            static::assertEquals($item->getPrice(), $item->getNetPrice());
        }
    }

    #[DataProvider('calculate_thereIsNoPriceWith_NAN_test_dataProvider')]
    public function testCalculateThereIsNoPriceWithNAN(Price $price): void
    {
        $messageTemplate = 'The %s with value: %s is NAN';

        $prices = $this->taxCalculator->calculate(0, [$price], false);
        $result = array_shift($prices);
        static::assertInstanceOf(Price::class, $result);

        static::assertFalse(
            is_nan($result->getPrice()),
            sprintf($messageTemplate, 'Price', $result->getPrice())
        );

        static::assertFalse(
            is_nan($result->getNetPrice()),
            sprintf($messageTemplate, 'NetPrice', $result->getNetPrice())
        );

        static::assertFalse(
            is_nan($result->getTax()),
            sprintf($messageTemplate, 'Tax', $result->getTax())
        );
    }

    /**
     * @return array<array<Price>>
     */
    public static function calculate_thereIsNoPriceWith_NAN_test_dataProvider(): array
    {
        return [
            [new Price(0, 0, 6, 0)],
            [new Price(0.0, 0.0, 7, 0.0)],
            [new Price('0', '0', 9, '0')],
            [new Price('0.0', '0.0', '10', '0.0')],
            [new Price('5,5', '4,0', 11, '1,1')],
            [new Price('0.51954864', '0.41954864', 13, '0.1')],
        ];
    }

    /**
     * @param Price[] $prices
     */
    private function sum(array $prices): float
    {
        return (float) array_sum(array_map(static fn (Price $price): float => $price->getPrice(), $prices));
    }
}
