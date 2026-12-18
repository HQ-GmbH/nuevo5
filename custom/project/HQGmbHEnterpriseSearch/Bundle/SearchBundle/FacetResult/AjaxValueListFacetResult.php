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

use Shopware\Bundle\SearchBundle\FacetResult\ValueListFacetResult;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\AjaxFacetResultInterface;
/**
 * Description of ValueListFacetResult
 *
 * @author christopher
 */
class AjaxValueListFacetResult extends ValueListFacetResult implements AjaxFacetResultInterface{
    
    protected $ajaxTemplate;
    
    public function __construct($facetName, $active, $label, $values, $fieldName, $attributes = array(), $template = 'frontend/listing/filter/facet-value-list.tpl', $ajaxTemplate = 'frontend/listing/filter/ajax/facet-value-list.tpl') {
        parent::__construct($facetName, $active, $label, $values, $fieldName, $attributes, null);
        $this->ajaxTemplate = $ajaxTemplate;
    }

    
    public function getAjaxTemplate() {
        return $this->ajaxTemplate;
    }

    

}
