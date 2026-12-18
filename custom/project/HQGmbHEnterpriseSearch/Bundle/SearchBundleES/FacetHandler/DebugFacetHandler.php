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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundleES\FacetHandler;

use Shopware\Bundle\SearchBundleES\HandlerInterface;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\DebugFacet;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use ONGR\ElasticsearchDSL\Search;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Bundle\SearchBundleES\ResultHydratorInterface;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;

/**
 * Description of DebugFacetHandler
 *
 * @author christopher
 */
class DebugFacetHandler implements HandlerInterface, ResultHydratorInterface {

    //put your code here

    public function handle(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context) {
        $search->setExplain(true);
    }

    public function supports(CriteriaPartInterface $criteriaPart) {
        return $criteriaPart instanceof DebugFacet;
    }

    public function hydrate(array $elasticResult, ProductNumberSearchResult $result, Criteria $criteria, ShopContextInterface $context) {

        if (!$criteria->hasFacet('hq_enterprise_search_debug'))
            return;
        foreach ($elasticResult['hits']['hits'] AS $hit) {
            $num = $hit['_source']['number'];
            foreach ($result->getProducts() AS $product) {
                if ($product->getNumber() == $num) {
                    if (isset($hit['_explanation'])) {
                        $struct = new \Shopware\Bundle\StoreFrontBundle\Struct\Attribute($hit['_explanation']);
                    } else {
                        $struct = new \Shopware\Bundle\StoreFrontBundle\Struct\Attribute([]);
                    }
                    $product->addAttribute('explanation', $struct);
                    break;
                }
            }
        }
    }

}
