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

namespace Nuevo5\Components\Price;

use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\Product\PriceGroup;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * Whether lists and shopping worlds show "from" because of graduated prices.
 */
final class GraduatedListPrice
{
    /**
     * Graduated prices of a product with a price group count only if they are switched on for lists
     * (useLastGraduationForCheapestPrice). Otherwise the discounts of the price group decide.
     */
    public static function isFromPrice(ListProduct $product, ShopContextInterface $context, bool $lastGraduation): bool
    {
        if (\count($product->getPrices()) <= 1) {
            return false;
        }
        if ($lastGraduation || !$product->isPriceGroupActive() || !$product->getPriceGroup() instanceof PriceGroup) {
            return true;
        }
        $priceGroup = $context->getPriceGroups()[$product->getPriceGroup()->getId()] ?? null;
        $discounts = $priceGroup instanceof PriceGroup ? array_values($priceGroup->getDiscounts()) : [];

        return \count($discounts) !== 1 || $discounts[0]->getQuantity() > 1;
    }
}
