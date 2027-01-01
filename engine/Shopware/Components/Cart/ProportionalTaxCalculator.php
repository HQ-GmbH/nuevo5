<?php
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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Cart;

use Nuevo5\Math\Rounding;
use Shopware\Components\Cart\Struct\Price;

class ProportionalTaxCalculator implements ProportionalTaxCalculatorInterface
{
    /**
     * Sums of net prices below this are only differences of floating point numbers
     */
    private const NOTHING = 1e-9;

    /**
     * nuevo5: calculated from the net amounts, the tax is added afterwards: the net amount is divided by the net value of
     * the products per tax rate. With a gross amount the net amount is the one whose shares plus tax give that gross
     * amount again. Shopware 5 divided the gross amount by the net values.
     *
     * {@inheritdoc}
     */
    public function calculate($discount, $prices, $isNetPrice)
    {
        $sumByTaxes = $this->sumByTax($prices);
        if ($sumByTaxes !== [] && max($sumByTaxes) > self::NOTHING) {
            // a tax rate with more credits than products gets no share, otherwise it would have the opposite sign
            $sumByTaxes = array_filter($sumByTaxes, static fn (float $net): bool => $net > -self::NOTHING);
        }
        if (abs(array_sum($sumByTaxes)) < self::NOTHING) {
            // Nothing to divide by, e.g. only free products: the whole amount at the highest rate, so that it is not lost
            $sumByTaxes = [(string) ($sumByTaxes === [] ? 0.0 : max(array_map(floatval(...), array_keys($sumByTaxes)))) => 1.0];
        }

        $value = 0.0;
        foreach ($sumByTaxes as $taxRate => $net) {
            $value += $isNetPrice ? $net : $net * (100 + (float) $taxRate) / 100;
        }

        $taxes = [];
        foreach ($sumByTaxes as $taxRate => $productsNet) {
            $taxRate = (float) $taxRate;
            $net = $discount * $productsNet / $value;
            $tax = $net * $taxRate / 100;
            $taxes[] = new Price($isNetPrice ? $net : $net + $tax, $net, $taxRate, $tax);
        }

        return $taxes;
    }

    /**
     * {@inheritdoc}
     */
    public function recalculatePercentageDiscount($percentage, array $prices, $isNetPrice)
    {
        $discounts = [];
        /** @var Price $price */
        foreach ($prices as $price) {
            $key = md5((string) $price->getTaxRate());

            if (!\array_key_exists($key, $discounts)) {
                $discounts[$key] = [
                    'price' => 0,
                    'netPrice' => 0,
                    'taxRate' => $price->getTaxRate(),
                ];
            }

            $newPrice = Rounding::round($price->getPrice() * ($percentage / 100), 2);

            $newNet = $newPrice / ((100 + $price->getTaxRate()) / 100);

            $discounts[$key]['price'] += $newPrice;
            $discounts[$key]['netPrice'] += $newNet;
        }

        return array_map(function ($item) use ($isNetPrice) {
            return new Price($item['price'], $isNetPrice ? $item['price'] : $item['netPrice'], $item['taxRate'], null);
        }, $discounts);
    }

    /**
     * {@inheritdoc}
     */
    public function hasDifferentTaxes(array $prices)
    {
        $taxes = array_map(function (Price $price) {
            return $price->getTaxRate();
        }, $prices);

        return \count(array_unique($taxes)) > 1;
    }

    /**
     * @param Price[] $prices
     *
     * @return array<string|int, float>
     */
    protected function sumByTax(array $prices)
    {
        $sum = [];
        foreach ($prices as $price) {
            $key = (string) $price->getTaxRate();
            $taxPrice = 0.0;
            if (\array_key_exists($key, $sum)) {
                $taxPrice = $sum[$key];
            }

            $taxPrice += $price->getNetPrice();

            $sum[$key] = $taxPrice;
        }

        return $sum;
    }
}
