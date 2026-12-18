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
use ONGR\ElasticsearchDSL\Aggregation\Bucketing\FilterAggregation;
use ONGR\ElasticsearchDSL\Aggregation\Metric\StatsAggregation;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery;
use Shopware\Bundle\SearchBundleES\PriceFieldMapper;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxPriceFacet;

/**
 * Description of AjaxPriceFacetHandler
 *
 * @author HQ GmbH
 */
class AjaxPriceFacetHandler implements HandlerInterface, ResultHydratorInterface {

    /**
     *
     * @var HandlerInterface|ResultHydratorInterface
     */
    private $decorated;
    
    /**
     * @var PriceFieldMapper
     */
    private $priceFieldMapper;

    function __construct($decorated, PriceFieldMapper $priceFieldMapper) {
        $this->decorated = $decorated;
        $this->priceFieldMapper = $priceFieldMapper;
    }

    public function handle(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context) {
        if ($criteriaPart instanceof AjaxPriceFacet) {
            $aggregation = new StatsAggregation('price');
            $field = $this->priceFieldMapper->getPriceField($criteria, $context);
            $aggregation->setField($field);
            $filter = new FilterAggregation('price_filter', new TermQuery('isMainVariant', true));
            $filter->addAggregation($aggregation);
            $search->addAggregation($filter);
        } else {
            $this->decorated->handle($criteriaPart, $criteria, $search, $context);
        }
    }

    public function hydrate(array $elasticResult, ProductNumberSearchResult $result, Criteria $criteria, ShopContextInterface $context) {

        if (isset($elasticResult['aggregations']['price_filter']['price'])) {
            $elasticResult['aggregations']['price'] = $elasticResult['aggregations']['price_filter']['price'];
        }
        

        $this->decorated->hydrate($elasticResult, $result, $criteria, $context);


        
//        if (!isset($elasticResult['aggregations']['price_filter']['price'])) {
//            return;
//        }
//
        if (!isset($elasticResult['aggregations']['price'])) {
            return;
        }
        $data = $elasticResult['aggregations']['price'];

        if ($data['count'] <= 0) {
            return;
        }
        if ($data['min'] == $data['max']) {
            return;
        }

        foreach ($result->getFacets() AS $facet) {
            if ($facet->getFacetName() == 'price' && $facet instanceof \Shopware\Bundle\SearchBundle\FacetResult\RangeFacetResult) {
                $facet->setTemplate(null);
                
                $result->addFacet(new \HQGmbHEnterpriseSearch\Bundle\SearchBundle\FacetResult\AjaxRangeFacetResult(
                        $facet->getFacetName(), 
                        $facet->isActive(), 
                        $facet->getLabel(), 
                        $facet->getMin(), 
                        $facet->getMax(), 
                        $facet->getActiveMin(),
                        $facet->getActiveMax(),
                        $facet->getMinFieldName(), 
                        $facet->getMaxFieldName(), 
                        $facet->getAttributes(),
                        null,
                        2,
                        'frontend/listing/filter/facet-currency-range.tpl',
                        'frontend/listing/filter/facet-currency-range.tpl'));
            }
        }
    }

    public function supports(CriteriaPartInterface $criteriaPart) {
        return $this->decorated->supports($criteriaPart);
    }

}
