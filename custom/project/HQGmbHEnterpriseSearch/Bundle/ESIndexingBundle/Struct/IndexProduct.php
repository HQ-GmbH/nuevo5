<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Struct;

use Shopware\Bundle\ESIndexingBundle\Struct\Product;

/**
 * Indexed product with the category names of the Enterprise Search ("hq_es_categories").
 */
class IndexProduct extends Product
{
    /**
     * @var string
     */
    protected $hq_es_categories = '';

    public static function fromProduct(Product $product, string $categories): self
    {
        $indexProduct = new self($product->getId(), $product->getVariantId(), $product->getNumber());
        // Same approach as Product::createFromListProduct(): copy every property of the core struct.
        foreach (get_object_vars($product) as $key => $value) {
            $indexProduct->$key = $value;
        }
        $indexProduct->hq_es_categories = $categories;

        return $indexProduct;
    }

    public function getHqEsCategories(): string
    {
        return $this->hq_es_categories;
    }
}
