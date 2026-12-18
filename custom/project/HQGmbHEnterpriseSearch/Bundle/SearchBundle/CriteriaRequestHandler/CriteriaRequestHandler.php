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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundle\CriteriaRequestHandler;

use Enlight_Controller_Request_RequestHttp as Request;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaRequestHandlerInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxSuggestionFacet;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\DebugFacet;

/**
 * Description of  CriteriaRequestHandler
 */
class CriteriaRequestHandler implements CriteriaRequestHandlerInterface {

    /**
     * {@inheritdoc}
     */
    public function handleRequest(Request $request, Criteria $criteria, ShopContextInterface $context) {

        if($request->getParam('explain', false)){
            $criteria->addFacet(new DebugFacet());
        }
        
        if ($criteria->hasCondition('search')) {
            /* @var $condition SearchTermCondition */
            $condition = $criteria->getCondition('search');

            $criteria->addFacet(
                    new AjaxSuggestionFacet($condition->getTerm())
            );
        }
    }

}
