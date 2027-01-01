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

use Nuevo5\Math\Cents;
use Nuevo5\Math\CentSplit;
use Shopware\Components\Cart\Struct\Price;

/**
 * Shares of a voucher, discount or surcharge per tax rate in whole cents. Each share becomes a position of the cart and
 * of the order; with fractions of a cent the positions would not add up to the amount.
 */
final class DividedPrices
{
    /**
     * @param Price[] $prices     from ProportionalTaxCalculatorInterface::calculate()
     * @param float   $amount     the amount that was divided
     * @param bool    $isNetPrice prices of a customer group with net prices: amount and shares are net
     *
     * @return Price[]
     */
    public static function inCents(array $prices, float $amount, bool $isNetPrice): array
    {
        $prices = array_values($prices);
        $shares = CentSplit::divide($amount, array_map(static fn (Price $price): float => (float) $price->getPrice(), $prices));

        return array_map(static function (Price $price, float $share) use ($isNetPrice): Price {
            $net = $isNetPrice ? $share : Cents::net($share, (float) $price->getTaxRate());

            return new Price($share, $net, $price->getTaxRate(), $net * $price->getTaxRate() / 100);
        }, $prices, $shares);
    }

    /**
     * Sums of amounts that are already rounded, without the differences of floating point numbers.
     *
     * @param Price[] $prices from ProportionalTaxCalculatorInterface::recalculatePercentageDiscount()
     *
     * @return Price[]
     */
    public static function rounded(array $prices): array
    {
        return array_map(static fn (Price $price): Price => new Price(
            Cents::round((float) $price->getPrice()),
            Cents::round((float) $price->getNetPrice()),
            $price->getTaxRate(),
            $price->getTax()
        ), $prices);
    }
}
