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

namespace HQGmbHEnterpriseSearch\SwagFuzzy;

use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductSearchInterface;

/**
 * Description of ProductSearch
 *
 * @author christopher
 */
class ProductSearch implements ProductSearchInterface {

    /**
     *
     * @var ProductSearchInterface
     */
    private $swagFuzzySearch;

    /**
     *
     * @var ProductSearchInterface
     */
    private $swagFuzzyDeco;

    function __construct(ProductSearchInterface $swagFuzzySearch, ProductSearchInterface $swagFuzzyDeco) {
        $this->swagFuzzySearch = $swagFuzzySearch;
        $this->swagFuzzyDeco = $swagFuzzyDeco;
    }

    public function search(Criteria $criteria, \Shopware\Bundle\StoreFrontBundle\Struct\ProductContextInterface $context) {
        $result = $this->swagFuzzyDeco->search($criteria, $context);//bypass swagfuzzy, due to bat check on keywordfacet

        $facets = $result->getFacets();
        foreach ($facets AS $facet) {
            if ($facet->getFacetName() === 'keyword_facet')
                Shopware()->Template()->assign('swagFuzzyFacets', $facets);
        }
        return $result;
    }

}
