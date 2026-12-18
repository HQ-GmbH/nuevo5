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

use Shopware\Bundle\SearchBundleES\HandlerInterface;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use ONGR\ElasticsearchDSL\Search;
use Shopware\Bundle\SearchBundleES\ResultHydratorInterface;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;

/**
 * Description of DummyFacetHandler
 *
 * @author christopher
 */
class KeywordFacetHandler implements HandlerInterface, ResultHydratorInterface {

    //put your code here
    public function handle(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context) {
        return false;
    }

    public function supports(CriteriaPartInterface $criteriaPart) {
        if (class_exists("SwagFuzzy\Bundle\SearchBundle\Facet\KeywordFacet") && $criteriaPart instanceof \SwagFuzzy\Bundle\SearchBundle\Facet\KeywordFacet)
            return true;
    }

    public function hydrate(array $elasticResult, ProductNumberSearchResult $result, Criteria $criteria, ShopContextInterface $context) {
        if (!$criteria->hasFacet('keyword_facet'))
            return;
        $facet = $criteria->getFacet('keyword_facet');
        $facetResult = new \Shopware\Bundle\SearchBundle\FacetResult\FacetResultGroup([], '', $facet->getName());
        $result->addFacet($facetResult);
    }

}
