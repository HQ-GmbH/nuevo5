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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle;

use Shopware\Bundle\ESIndexingBundle\MappingInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Shopware\Bundle\ESIndexingBundle\FieldMappingInterface;

/**
 * Description of ProductMapping
 *
 * @author christopher
 */
class ProductMapping implements MappingInterface{
    
    /**
     *
     * @var MappingInterface
     */
    private $coreMapping;
    /**
     *
     * @var FieldMappingInterface
     */
    private $fieldMapping;
    
    function __construct(MappingInterface $coreMapping, FieldMappingInterface $fieldMapping) {
        $this->coreMapping = $coreMapping;
        $this->fieldMapping = $fieldMapping;
    }

    public function get(Shop $shop) {
        $mapping = $this->coreMapping->get($shop);
        $mapping['properties']['hq_es_categories'] = $this->fieldMapping->getLanguageField($shop);
       
        return $mapping;
    }

    public function getType() {
        return $this->coreMapping->getType();
    }

}
