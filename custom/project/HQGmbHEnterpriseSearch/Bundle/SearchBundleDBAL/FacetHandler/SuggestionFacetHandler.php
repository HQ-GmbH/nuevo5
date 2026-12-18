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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundleDBAL\FacetHandler;

use Shopware\Bundle\SearchBundleDBAL\PartialFacetHandlerInterface;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxSuggestionFacet;
use Shopware\Bundle\SearchBundle\FacetInterface;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListItem;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListFacetResult;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * Description of SuggestionFacetHandler
 *
 * @author christopher
 */
class SuggestionFacetHandler implements PartialFacetHandlerInterface {

    //put your code here
    public function generatePartialFacet(FacetInterface $facet, Criteria $reverted, Criteria $criteria, ShopContextInterface $context) {
        $list = [];
        $list[] = new ValueListItem('dummy1', "DUMMY1", false);
        $list[] = new ValueListItem('dummy2', "DUMMY2", false);
        $list[] = new ValueListItem('dummy3', "DUMMY3", false);
        Shopware()->Template()->assign('HQGmbHEnterpriseSearchSuggestion', ['test', 'values', 'for', 'dev']);
        return new ValueListFacetResult('dummy', false, "DUMMY", $list, 'dummyField');
    }

    public function supportsFacet(FacetInterface $facet) {
        return $facet instanceof AjaxSuggestionFacet;
    }

}
