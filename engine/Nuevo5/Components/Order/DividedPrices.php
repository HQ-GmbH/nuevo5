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
     * @param bool    $isNetPrice prices of a customer group with net prices: the shares are net
     *
     * @return Price[]
     */
    public static function inCents(array $prices, float $amount, bool $isNetPrice): array
    {
        $prices = array_values($prices);
        if ($isNetPrice) {
            return array_map(static function (Price $price): Price {
                $net = Rounding::round($price->getPrice(), 2);

                return new Price($net, $net, $price->getTaxRate(), $net * $price->getTaxRate() / 100);
            }, $prices);
        }

        $shares = CentSplit::divide($amount, array_map(static fn (Price $price): float => (float) $price->getPrice(), $prices));

        return array_map(static function (Price $price, float $gross): Price {
            $net = $gross / (100 + $price->getTaxRate()) * 100;

            return new Price($gross, $net, $price->getTaxRate(), $gross - $net);
        }, $prices, $shares);
    }
}
