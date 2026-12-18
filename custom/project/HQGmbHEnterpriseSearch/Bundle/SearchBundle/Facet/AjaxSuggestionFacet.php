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
namespace HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet;

use HQGmbHEnterpriseSearch\Bundle\SearchBundle\AjaxFacetInterface;
/**
 * Description of Suggestion
 *
 * @author christopher
 */
class AjaxSuggestionFacet implements AjaxFacetInterface{
    
    /**
     *
     * @var string
     */
    private $term;
    
    public function __construct($term) {
        $this->term = $term;
    }
    
    public function getName() {
        return "hq_enterprise_search_suggestion";
    }

    public function getTerm() {
        return $this->term;
    }
    

}
