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

use Shopware\Bundle\CartBundle\CartKey;
use Shopware\Bundle\CartBundle\CheckoutKey;

/**
 * What the customer pays for the cart of the checkout, including the shipping costs: payment and order read it here.
 */
final class PayableAmount
{
    /**
     * @param array<string, mixed> $basket from Shopware_Controllers_Frontend_Checkout::getBasket()
     */
    public static function of(array $basket, bool $taxFree): float
    {
        return $taxFree ? (float) ($basket[CartKey::AMOUNT_NET_NUMERIC] ?? 0) : self::withTax($basket);
    }

    /**
     * Only carts with net prices have an extra total with tax. 0.00 is a total there, not a missing value.
     *
     * @param array<string, mixed> $basket
     */
    public static function withTax(array $basket): float
    {
        $withTax = (float) ($basket[CartKey::AMOUNT_WITH_TAX_NUMERIC] ?? 0);

        return $withTax !== 0.0 || self::hasNetPrices($basket) ? $withTax : (float) ($basket[CartKey::AMOUNT_NUMERIC] ?? 0);
    }

    /**
     * @param array<string, mixed> $basket
     */
    public static function hasNetPrices(array $basket): bool
    {
        return isset($basket[CheckoutKey::AMOUNT_WITH_TAX]);
    }
}
