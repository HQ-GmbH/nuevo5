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
use Shopware\Bundle\SearchBundleES\FacetHandler\ManufacturerFacetHandler;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxManufacturerFacet;
use HQGmbHEnterpriseSearch\Components\SettingProviderInterface;

/**
 * Description of AjaxManufacturerHandler
 *
 * @author christopher
 */
class AjaxManufacturerFacetHandler implements HandlerInterface, ResultHydratorInterface {

    /**
     *
     * @var HandlerInterface|ResultHydratorInterface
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
        if ($criteriaPart instanceof AjaxManufacturerFacet) {
            $aggregation = new TermsAggregation('manufacturer');
            $aggregation->setField('manufacturer.id');
            $aggregation->addParameter('size', ManufacturerFacetHandler::AGGREGATION_SIZE);
            $filter = new FilterAggregation('manufacturer_filter', new TermQuery('isMainVariant', true));
            $filter->addAggregation($aggregation);
            $search->addAggregation($filter);
        } else {
            $this->decorated->handle($criteriaPart, $criteria, $search, $context);
        }
    }

    public function hydrate(array $elasticResult, ProductNumberSearchResult $result, Criteria $criteria, ShopContextInterface $context) {
        
        $setting = $this->settingProvider->getSetting();

        if (isset($elasticResult['aggregations']['manufacturer_filter']['manufacturer'])) {
            $elasticResult['aggregations']['manufacturer'] = $elasticResult['aggregations']['manufacturer_filter']['manufacturer'];
        }
        

        $this->decorated->hydrate($elasticResult, $result, $criteria, $context);


        
        if (!isset($elasticResult['aggregations']['manufacturer_filter']['manufacturer'])) {
            return;
        }

        $buckets = $elasticResult['aggregations']['manufacturer_filter']['manufacturer']['buckets'];

        if (empty($buckets)) {
            return;
        }
        $foo = [];
        foreach ($buckets AS $tmp) {
            $foo[$tmp['key']] = $tmp['doc_count'];
        }

        foreach ($result->getFacets() AS $facet) {
            if ($facet->getFacetName() == 'manufacturer' && $facet instanceof \Shopware\Bundle\SearchBundle\FacetResult\ValueListFacetResult) {
                $facet->setTemplate(null);
                $values = $facet->getValues();
                $newValues = [];
                foreach ($values AS $value) {
                    if(!$setting->getHidePossibleResults()){
                        $newValues[] = new \Shopware\Bundle\SearchBundle\FacetResult\ValueListItem($value->getId(), $value->getLabel() . ' (' . ($foo[$value->getId()] ?? 0) . ')', $value->isActive(), $value->getAttributes());
                    } else{
                        $newValues[] = new \Shopware\Bundle\SearchBundle\FacetResult\ValueListItem($value->getId(), $value->getLabel(), $value->isActive(), $value->getAttributes());
                    }
                }
                $result->addFacet(new \HQGmbHEnterpriseSearch\Bundle\SearchBundle\FacetResult\AjaxValueListFacetResult($facet->getFacetName(), $facet->isActive(), $facet->getLabel(), $newValues, $facet->getFieldName(), $facet->getAttributes()));
            }
        }
    }

    public function supports(CriteriaPartInterface $criteriaPart) {
        return $this->decorated->supports($criteriaPart);
    }

}
