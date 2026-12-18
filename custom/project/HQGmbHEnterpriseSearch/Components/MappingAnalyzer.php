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

namespace HQGmbHEnterpriseSearch\Components;

use Shopware\Bundle\ESIndexingBundle\MappingInterface;
use Shopware\Bundle\ESIndexingBundle\Product\ProductMapping;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;

/**
 * Description of MappingAnalyzer
 *
 * @author christopher
 */
class MappingAnalyzer {

    private $productMapping;
    private $shop;

    public function __construct(MappingInterface $productMapping, ?Shop $shop = null) {
        if ($productMapping->getType() != ProductMapping::TYPE)
            throw new \InvalidArgumentException("Provided mapping has wrong type. " . ProductMapping::TYPE . " required.");
        $this->productMapping = $productMapping;
        $this->shop = $shop;
    }

    public function getMappingData(?Shop $shop = null) {
        if (!$shop)
            $shop = $this->shop;

        $data = $this->productMapping->get($shop);
        $data = $this->convertData($data);
        return $data;
    }

    private function convertData(array $data, $prefix = "") {
        $return = [];
        foreach ($data['properties'] AS $name => $meta) {
            if(isset($meta['type']) && $meta['type'] != 'text')
                continue;
            $return[] = ['fieldName' => $prefix.$name];
            if (isset($meta['properties'])) {
                $return = array_merge($return,$this->convertData($meta, $prefix.$name."."));                
            }
        }

        return $return;
    }

}
