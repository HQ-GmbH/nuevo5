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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundleES\ConditionHandler;

use Shopware\Bundle\SearchBundleES\PartialConditionHandlerInterface;
use Shopware\Bundle\SearchBundleES\HandlerInterface;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use ONGR\ElasticsearchDSL\Search;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Bundle\SearchBundleES\ResultHydratorInterface;

/**
 * Description of SearchTermConditionHandler
 *
 * @author christopher
 */
class SearchTermConditionHandler implements PartialConditionHandlerInterface, ResultHydratorInterface {

    /**
     *
     * @var PartialConditionHandlerInterface 
     */
    private $decorated;
    
    public function __construct($decorated) {
        $this->decorated = $decorated;
    }
    
    public function handle(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context) {
        $search->addSuggest(new \ONGR\ElasticsearchDSL\Suggest\Suggest('test', 'term', $criteriaPart->getTerm(), 'name'));
    }

    public function supports(CriteriaPartInterface $criteriaPart) {
        return $this->decorated->supports($criteriaPart);
    }

    public function handleFilter(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context) {
        $this->decorated->handleFilter($criteriaPart, $criteria, $search, $context);
        $search->addSuggest(new \ONGR\ElasticsearchDSL\Suggest\Suggest('test2', 'term', $criteriaPart->getTerm(), 'name'));
    }

    public function handlePostFilter(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context) {
        $this->handleFilter($criteriaPart, $criteria, $search, $context);
    }

    public function hydrate(array $elasticResult, \Shopware\Bundle\SearchBundle\ProductNumberSearchResult $result, Criteria $criteria, ShopContextInterface $context) {
        if(!$result->hasAttribute('swag_elastic_search'))
            $result->addAttribute ('swag_elastic_search', new \Shopware\Bundle\StoreFrontBundle\Struct\Attribute ());
        $result->getAttribute('swag_elastic_search')->set('suggestion' , $this->createSuggestStructs($elasticResult));                        
    }
    
    private function createSuggestStructs($raw) {
        $result = [];
        foreach ($raw['suggest'] as $name => $tmp) {
            $result[$name] = [];
            foreach ($tmp AS $data) {
                if (count($data['options']) == 0)
                    continue;
                
                foreach ($data['options'] AS $suggest) {
                    $result[$name][] = $suggest['text'];
                }
            }
        }
        return $result;
    }

}
