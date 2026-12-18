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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundle\FacetResult;

use Shopware\Bundle\SearchBundle\FacetResult\RangeFacetResult;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\AjaxFacetResultInterface;
/**
 * Description of ValueListFacetResult
 *
 * @author HQ GmbH
 */
class AjaxRangeFacetResult extends RangeFacetResult implements AjaxFacetResultInterface{
    
    protected $ajaxTemplate;
    
    public function __construct(
            $facetName, 
            $active, 
            $label, 
            $min, 
            $max, 
            $activeMin, 
            $activeMax, 
            $minFieldName, 
            $maxFieldName, 
            $attributes = array(), 
            $suffix = null,
            $digits = 2,
            $template = 'frontend/listing/filter/facet-range.tpl',
            $ajaxTemplate = 'frontend/listing/filter/facet-range.tpl') {
        parent::__construct(
            $facetName, 
            $active, 
            $label, 
            $min, 
            $max, 
            $activeMin, 
            $activeMax, 
            $minFieldName, 
            $maxFieldName, 
            $attributes, 
            $suffix,
            $digits,
            $template);
            $this->ajaxTemplate = $ajaxTemplate;
    }

    
    public function getAjaxTemplate() {
        return $this->ajaxTemplate;
    }

    

}

