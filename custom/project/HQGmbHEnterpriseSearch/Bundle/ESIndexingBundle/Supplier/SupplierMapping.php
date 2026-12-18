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
namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Supplier;

use Shopware\Bundle\ESIndexingBundle\FieldMappingInterface;
use Shopware\Bundle\ESIndexingBundle\MappingInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
/**
 * Description of SupplierMapping
 *
 * @author christopher
 */
class SupplierMapping implements MappingInterface{
   
    const TYPE = 'supplier';
    
    /**
     *
     * @var FieldMappingInterface
     */
    private $fieldMapping;
    
    function __construct(FieldMappingInterface $fieldMapping) {
        $this->fieldMapping = $fieldMapping;
    }

    
    public function get(Shop $shop){
        return [
            'properties'=>[
                'id'=>['type'=>'long'],
                'name'=>$this->fieldMapping->getLanguageField($shop),
                'cover'=>$this->fieldMapping->getLanguageField($shop),
                'meta_title'=>$this->fieldMapping->getLanguageField($shop),
                'meta_keywords'=>$this->fieldMapping->getLanguageField($shop),
                'meta_description'=>$this->fieldMapping->getLanguageField($shop),
                'description'=>$this->fieldMapping->getLanguageField($shop)
            ]
        ];
    }

    public function getType(){
        return self::TYPE;
    }
}
