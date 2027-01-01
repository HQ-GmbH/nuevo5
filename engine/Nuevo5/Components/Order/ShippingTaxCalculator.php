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

namespace Nuevo5\Components\Order;

use Nuevo5\Math\CentSplit;
use Nuevo5\Math\Rounding;
use Shopware\Components\Cart\ProportionalTaxCalculatorInterface;
use Shopware\Components\Cart\Struct\Price;

/**
 * The only place that calculates the tax of shipping costs per tax rate in whole cents.
 */
final class ShippingTaxCalculator
{
    /**
     * Net amounts up to one cent off are kept: the shop, plugins and connected systems round in different ways.
     */
    private const TOLERANCE = 0.011;

    public function __construct(private readonly ProportionalTaxCalculatorInterface $calculator)
    {
    }

    /**
     * Divided by the products of the order. With products of one tax rate this rate applies, without products the
     * given one. Positions with a negative price, for example a manual credit, reduce the share of their tax rate down
     * to nothing, but not below: shipping costs never have a negative share.
     *
     * @param Price[] $products prices of the products, also with 0 %, without discounts and vouchers
     */
    public function divide(float $gross, array $products, float $otherwise): ShippingTaxes
    {
        $products = self::withoutNegativeRates($products);
        $rates = self::rates($products);
        if (\count($rates) < 2) {
            return $this->single($gross, $rates[0] ?? $otherwise, null, true);
        }
        $highest = max($rates);

        $shares = [];
        $net = array_sum(array_map(static fn (Price $price): float => (float) $price->getNetPrice(), $products));
        if (abs($net) < 1e-9) {
            // only products without a price: nothing to divide by
            return $this->single($gross, $highest, null, true);
        }
        // one unit is enough to get the shares, also with free shipping
        foreach ($this->calculator->calculate(100.0, $products, false) as $price) {
            $rate = number_format((float) $price->getTaxRate(), 2, '.', '');
            $shares[$rate] = ($shares[$rate] ?? 0.0) + (float) $price->getPrice();
        }
        ksort($shares, SORT_NUMERIC);

        $lines = [];
        $rates = array_keys($shares);
        foreach (CentSplit::divide($gross, array_values($shares)) as $index => $part) {
            $lines[] = self::line($part, (float) $rates[$index]);
        }

        return $lines === [] ? $this->single($gross, $highest, null, true) : new ShippingTaxes($lines, true);
    }

    /**
     * One tax rate for the shipping costs. The given net amount is kept if it fits to the rate.
     */
    public function single(float $gross, float $rate, ?float $net = null, bool $followsProducts = false): ShippingTaxes
    {
        return new ShippingTaxes([self::line($gross, $rate, $net)], $followsProducts);
    }

    public function taxFree(float $amount, bool $followsProducts = false): ShippingTaxes
    {
        return new ShippingTaxes([self::line($amount, 0.0)], $followsProducts);
    }

    /**
     * Orders from connected systems often have gross and net shipping costs without a tax rate. Looks for the rate that
     * fits: first those of the products, then the division by the products, then the other rates of the shop. Null if
     * none fits; nothing is guessed then.
     *
     * @param Price[]     $products
     * @param list<float> $otherRates
     */
    public function fromAmounts(float $gross, float $net, array $products, array $otherRates): ?ShippingTaxes
    {
        $rates = self::rates($products);
        $rate = self::fitting($gross, $net, $rates);
        if ($rate === null && \count($rates) > 1) {
            $divided = $this->divide($gross, $products, 0.0);
            if (abs($divided->net() - $net) < self::TOLERANCE) {
                return $divided;
            }
        }
        $rate ??= self::fitting($gross, $net, [...$otherRates, 0.0]);

        return $rate === null ? null : $this->single($gross, $rate, $net);
    }

    /**
     * @param list<float> $rates
     */
    private static function fitting(float $gross, float $net, array $rates): ?float
    {
        // with equal deviation, as with free shipping, the highest rate
        rsort($rates);
        $found = null;
        $best = self::TOLERANCE;
        foreach ($rates as $rate) {
            $deviation = Rounding::round(abs($gross / (100 + $rate) * 100 - $net), 6);
            if ($deviation < $best) {
                $best = $deviation;
                $found = $rate;
            }
        }

        return $found;
    }

    private static function line(float $gross, float $rate, ?float $net = null): ShippingTaxLine
    {
        $gross = Rounding::round($gross, 2);
        $exact = $gross / (100 + $rate) * 100;
        $net = $net === null || $rate === 0.0 || abs($exact - $net) >= self::TOLERANCE ? $exact : $net;
        $net = Rounding::round($net, 2);

        return new ShippingTaxLine($rate, $gross, $net, Rounding::round($gross - $net, 2));
    }

    /**
     * Leaves out the tax rates whose products are negative in total, unless no rate is positive.
     *
     * @param Price[] $products
     *
     * @return Price[]
     */
    private static function withoutNegativeRates(array $products): array
    {
        $sums = [];
        foreach ($products as $price) {
            $rate = (string) $price->getTaxRate();
            $sums[$rate] = ($sums[$rate] ?? 0.0) + (float) $price->getNetPrice();
        }
        if ($sums === [] || max($sums) < 1e-9) {
            return $products;
        }

        return array_filter($products, static fn (Price $price): bool => $sums[(string) $price->getTaxRate()] > -1e-9);
    }

    /**
     * @param Price[] $products
     *
     * @return list<float>
     */
    private static function rates(array $products): array
    {
        return array_map(floatval(...), array_values(array_unique(array_map(static fn (Price $price): string => (string) $price->getTaxRate(), $products))));
    }
}
