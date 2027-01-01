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

namespace Nuevo5\Components\Price;

use Nuevo5\Math\Cents;

/**
 * Price after the discount of a price group, for product pages, lists and the search index. Like the basket, see
 * sBasket::getTaxesForUpdateProduct(): the price in the currency and tax display of the customer is rounded first, then
 * the discount is taken off and the result is rounded again.
 */
final class PriceGroupPrice
{
    /**
     * @param float $price   already rounded, without the discount
     * @param float $percent discount of the price group
     */
    public static function discounted(float $price, float $percent): float
    {
        // Six decimals at most, as in sArticles::sRound()
        return Cents::round(round($price / 100 * (100 - $percent), 6));
    }

    /**
     * The same in the database, in two points unlike a plain ROUND():
     * - 15 significant digits first, as in Rounding::round().
     * - Decimal numbers, because the database rounds half a cent of a floating point number to the next even one.
     *
     * @param string $price   SQL of the price before the first rounding, without the discount
     * @param string $percent SQL of the discount
     */
    public static function sql(string $price, string $percent): string
    {
        $digits = \sprintf('ROUND(%1$s, 14 - FLOOR(LOG10(GREATEST(%1$s, 0.01))))', $price);

        return \sprintf('ROUND(CAST(ROUND(CAST(%s AS DECIMAL(30, 16)), 2) / 100 * (100 - %s) AS DECIMAL(30, 6)), 2)', $digits, $percent);
    }
}
