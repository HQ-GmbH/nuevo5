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
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * Description of SuggestionFacetHandler
 *
 * @author christopher
 */
class SuggestionFacetHandler implements PartialFacetHandlerInterface {

    /**
     * The suggestions need Elasticsearch; without it (DBAL search) there is no suggestion facet.
     */
    public function generatePartialFacet(FacetInterface $facet, Criteria $reverted, Criteria $criteria, ShopContextInterface $context) {
        return null;
    }

    public function supportsFacet(FacetInterface $facet) {
        return $facet instanceof AjaxSuggestionFacet;
    }

}
