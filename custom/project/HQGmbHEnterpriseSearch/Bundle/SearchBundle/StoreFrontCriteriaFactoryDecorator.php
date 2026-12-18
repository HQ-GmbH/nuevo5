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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundle;

use Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxSuggestionFacet;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxCategoryFacet;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxManufacturerFacet;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxPriceFacet;
/**
 * Description of StoreFrontCriteriaFactoryDecorator
 *
 * @author christopher
 */
class StoreFrontCriteriaFactoryDecorator implements StoreFrontCriteriaFactoryInterface {

    /**
     *
     * @var StoreFrontCriteriaFactoryInterface
     */
    private $decorated;

    public function __construct(StoreFrontCriteriaFactoryInterface $deco) {
        $this->decorated = $deco;
    }

    public function createAjaxCountCriteria(\Enlight_Controller_Request_Request $request, ShopContextInterface $context) {
        return $this->decorated->createAjaxCountCriteria($request, $context);
    }

    public function createAjaxListingCriteria(\Enlight_Controller_Request_Request $request, ShopContextInterface $context) {
        return $this->decorated->createAjaxListingCriteria($request, $context);
    }

    public function createAjaxSearchCriteria(\Enlight_Controller_Request_Request $request, ShopContextInterface $context) {
        $criteria = $this->decorated->createAjaxSearchCriteria($request, $context);

        if (!$criteria->hasCondition('search')) {
            return $criteria;
        }
        
        /* @var $condition SearchTermCondition */
        $condition = $criteria->getCondition('search');
        $criteria->addFacet(
                new AjaxSuggestionFacet($condition->getTerm())
        );
        $categoryFacet = new AjaxCategoryFacet();
        if (!$criteria->hasFacet($categoryFacet->getName()))
            $criteria->addFacet($categoryFacet);
        $manuFacet = new AjaxManufacturerFacet();
        if (!$criteria->hasFacet($manuFacet->getName()))
            $criteria->addFacet($manuFacet);
        $priceFacet = new AjaxPriceFacet();
        if (!$criteria->hasFacet($priceFacet->getName()))
            $criteria->addFacet($priceFacet);
        return $criteria;
    }

    public function createBaseCriteria($categoryIds, ShopContextInterface $context) {
        return $this->decorated->createBaseCriteria($categoryIds, $context);
    }

    public function createListingCriteria(\Enlight_Controller_Request_Request $request, ShopContextInterface $context) {
        return $this->decorated->createListingCriteria($request, $context);
    }

    public function createProductNavigationCriteria(\Enlight_Controller_Request_Request $request, ShopContextInterface $context, $categoryId) {
        return $this->decorated->createProductNavigationCriteria($request, $context, $categoryId);
    }

    public function createSearchCriteria(\Enlight_Controller_Request_Request $request, ShopContextInterface $context) {
        return $this->decorated->createSearchCriteria($request, $context);
    }

}
