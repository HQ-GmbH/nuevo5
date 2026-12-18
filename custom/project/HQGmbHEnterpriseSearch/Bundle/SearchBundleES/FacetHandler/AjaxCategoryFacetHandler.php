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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundleES\FacetHandler;

use Shopware\Bundle\SearchBundleES\HandlerInterface;
use Shopware\Bundle\SearchBundleES\ResultHydratorInterface;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use ONGR\ElasticsearchDSL\Search;
use ONGR\ElasticsearchDSL\Aggregation\Bucketing\TermsAggregation;
use ONGR\ElasticsearchDSL\Aggregation\Bucketing\FilterAggregation;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\SearchBundleES\FacetHandler\CategoryFacetHandler;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxCategoryFacet;
use HQGmbHEnterpriseSearch\Components\SettingProviderInterface;


/**
 * Description of AjaxCategoryFacetHandler
 *
 * @author christopher
 */
class AjaxCategoryFacetHandler implements HandlerInterface, ResultHydratorInterface {

    /**
     *
     * @var HandlerInteface|ResultHydratorInterface
     */
    private $decorated;
    
    /**
     *
     * @var SettingProviderInterface
     */
    private $settingProvider;

    function __construct($decorated, SettingProviderInterface $settingProvider) {
        $this->decorated = $decorated;
        $this->settingProvider = $settingProvider;
    }

    public function handle(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context) {
        if ($criteriaPart instanceof AjaxCategoryFacet) {
            $aggregation = new TermsAggregation('category');
            $aggregation->setField('categoryIds');
            $aggregation->addParameter('size', CategoryFacetHandler::AGGREGATION_SIZE);
            
            $filter = new FilterAggregation('category_filter', new TermQuery('isMainVariant', true));
            $filter->addAggregation($aggregation);
            $search->addAggregation($filter);
        } else {
            $this->decorated->handle($criteriaPart, $criteria, $search, $context);
        }
    }

    public function hydrate(array $elasticResult, ProductNumberSearchResult $result, Criteria $criteria, ShopContextInterface $context) {
        $setting = $this->settingProvider->getSetting();
        
        if (isset($elasticResult['aggregations']['category_filter']['category'])) {
            $elasticResult['aggregations']['category'] = $elasticResult['aggregations']['category_filter']['category'];
        }
        
        $elasticResult['aggregations']['category'] = $elasticResult['aggregations']['category_filter']['category'];

        $this->decorated->hydrate($elasticResult, $result, $criteria, $context);




        
        if (!isset($elasticResult['aggregations']['category_filter']['category'])) {
            return;
        }

        $buckets = $elasticResult['aggregations']['category_filter']['category']['buckets'];

        if (empty($buckets)) {
            return;
        }
        $aggregation = [];
        foreach ($buckets AS $tmp) {
            $aggregation[$tmp['key']] = $tmp['doc_count'];
        }

        foreach ($result->getFacets() AS $facet) {
            if ($facet->getFacetName() == 'category' && $facet instanceof \Shopware\Bundle\SearchBundle\FacetResult\TreeFacetResult) {
                $facet->setTemplate(null);
                $values = $facet->getValues();
                $newValues = $this->traverseTreeValues($values, $aggregation, $setting);

                $result->addFacet(new \HQGmbHEnterpriseSearch\Bundle\SearchBundle\FacetResult\AjaxTreeFacetResult($facet->getFacetName(), $facet->getFieldName(), $facet->isActive(), $facet->getLabel(), $newValues, $facet->getAttributes()));
            }
        }
    }

    private function traverseTreeValues($values, $aggregation, $setting) {
        $newValues = [];
        
        foreach ($values AS $value) {
            $currentValues = $this->traverseTreeValues($value->getValues(), $aggregation, $setting);
            if(!$setting->getHidePossibleResults()){
                $newValues[] = new \Shopware\Bundle\SearchBundle\FacetResult\TreeItem($value->getId(), $value->getLabel() . " ({$aggregation[$value->getId()]})", $value->isActive(), $currentValues, $value->getAttributes());
            } else{
                $newValues[] = new \Shopware\Bundle\SearchBundle\FacetResult\TreeItem($value->getId(), $value->getLabel(), $value->isActive(), $currentValues, $value->getAttributes());
            }
        }
        return $newValues;
    }

    public function supports(CriteriaPartInterface $criteriaPart) {
        return $this->decorated->supports($criteriaPart);
    }

}
