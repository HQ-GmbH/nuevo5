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

use Shopware\Bundle\ESIndexingBundle\FieldMappingInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use HQGmbHEnterpriseSearch\Components\PhoneticHelper;

/**
 * Description of FieldMapping
 *
 * @author christopher
 */
class FieldMapping implements FieldMappingInterface {

    private $decorated;

    public function __construct(FieldMappingInterface $decorated) {
        $this->decorated = $decorated;
    }

    public function getLanguageField(Shop $shop) {
        $mapping = $this->decorated->getLanguageField($shop);
        $mapping['fields']['suffix_analyzer'] = [
            'type' => 'text',
            'fielddata' => true,
            'analyzer' => 'suffix_analyzer'
        ];
        $mapping['fields']['autocomplete'] = [
            'type' => 'text',
            'analyzer' => 'autocomplete_analyzer',
        ];
        $mapping['fields'][PhoneticHelper::PHONETIC_FIELD_KOELNER] = [
            'type' => 'text',
            'fielddata' => true,
            'analyzer' => 'koelnerphonetik_analyzer'
        ];
        $mapping['fields'][PhoneticHelper::PHONETIC_FIELD_SOUNDEX] = [
            'type' => 'text',
            'fielddata' => true,
            'analyzer' => 'soundex_analyzer'
        ];
        $mapping['fields'][PhoneticHelper::PHONETIC_FIELD_METAPHONE] = [
            'type' => 'text',
            'fielddata' => true,
            'analyzer' => 'metaphone_analyzer'
        ];
        $mapping['fields']['synonym_analyzer'] = [
            'type' => 'text',
            'fielddata' => true,
            'analyzer' => 'synonym_analyzer'
        ];
        $mapping['fields']['german_analyzer'] = [
            'type' => 'text',
            'analyzer' => 'german_analyzer'
        ];
        return $mapping;
    }

    public function getPriceField(ShopContextInterface $context) {
        return $this->decorated->getPriceField($context);
    }

}
