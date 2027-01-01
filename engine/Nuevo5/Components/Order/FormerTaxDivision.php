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

use Shopware\Components\Cart\Struct\Price;

/**
 * The division of a gross amount as Shopware 5 calculates it: the gross amount in proportion to the net values of the
 * products. Only for amounts that were calculated this way at the time of purchase: documents of orders from before the
 * tax of the shipping costs was stored, and orders from connected systems. Everything else uses
 * {@see \Shopware\Components\Cart\ProportionalTaxCalculatorInterface::calculate()}.
 */
final class FormerTaxDivision
{
    /**
     * @param Price[] $products
     *
     * @return list<Price> not rounded
     */
    public static function divide(float $gross, array $products): array
    {
        $sums = [];
        foreach ($products as $price) {
            $rate = (string) $price->getTaxRate();
            $sums[$rate] = ($sums[$rate] ?? 0.0) + (float) $price->getNetPrice();
        }
        $total = array_sum($sums);
        if ((float) $total === 0.0) {
            // only products without a price: everything at the highest rate
            $sums = [(string) ($sums === [] ? 0.0 : max(array_map(floatval(...), array_keys($sums)))) => 1.0];
            $total = 1.0;
        }

        $shares = [];
        foreach ($sums as $rate => $sum) {
            $share = $gross * $sum / $total;
            $net = $share / (100 + (float) $rate) * 100;
            $shares[] = new Price($share, $net, (float) $rate, $share - $net);
        }

        return $shares;
    }
}
