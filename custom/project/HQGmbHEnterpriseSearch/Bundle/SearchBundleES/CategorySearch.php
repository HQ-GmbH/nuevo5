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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundleES;

use Elasticsearch\Client;
use ONGR\ElasticsearchDSL\Query\FullText\MultiMatchQuery;
use ONGR\ElasticsearchDSL\Query\Compound\BoolQuery;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery;
use Shopware\Bundle\ESIndexingBundle\IndexFactoryInterface;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductSearchInterface;
use Shopware\Bundle\StoreFrontBundle\Struct;
use Shopware\Bundle\StoreFrontBundle\Struct\ProductContextInterface;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Category\Struct\Category;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Category\CategoryMapping;
use HQGmbHEnterpriseSearch\Components\SettingProviderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Description of CategorySearch
 *
 * @author christopher
 */
class CategorySearch implements ProductSearchInterface {

    /**
     * @var ProductSearchInterface
     */
    private $coreService;

    /**
     * @var Client
     */
    private $client;

    /**
     * @var IndexFactoryInterface
     */
    private $indexFactory;

    /**
     * @var SettingProviderInterface
     */
    private $settingProvider;

    /**
     * @var ContainerInterface
     */
    private $container;

    /**
     * @param Client $client
     * @param ProductSearchInterface $coreService
     * @param IndexFactoryInterface $indexFactory
     */
    public function __construct(
            Client $client, ProductSearchInterface $coreService, IndexFactoryInterface $indexFactory, SettingProviderInterface $settingProvider, ContainerInterface $container
    ) {
        $this->coreService = $coreService;
        $this->client = $client;
        $this->indexFactory = $indexFactory;
        $this->settingProvider = $settingProvider;
        $this->container = $container;
    }

    public function search(Criteria $criteria, ProductContextInterface $context) {

        $result = $this->coreService->search($criteria, $context);
        $this->settings = $this->settingProvider->getSetting();

        if ($criteria->hasCondition('search')) {
            $category = $this->searchCategory($criteria, $context);
            if ($result->hasAttribute('swag_elastic_search')) {
                $attr = $result->getAttribute('swag_elastic_search');
                $attr->set('category', $category);
            } else {
                $result->addAttribute('swag_elastic_search', new Struct\Attribute(['category' => $category]));
            }
        }

        return $result;
    }

    private function searchCategory(Criteria $criteria, ProductContextInterface $context) {

        /* @var $condition SearchTermCondition */
        $condition = $criteria->getCondition('search');
        $query = $this->createSearchQuery($condition);

        if (class_exists("Shopware\Bundle\ESIndexingBundle\EsSearch")) {
            $search = new \Shopware\Bundle\ESIndexingBundle\EsSearch();
        } else {
            $search = new \ONGR\ElasticsearchDSL\Search();
        }

        $search->addQuery($query);
        $search->setFrom(0)->setSize($this->settings->getCategoryMaxItems());

        if (version_compare($this->container->getParameter('shopware.release.version'), "5.5", '>=')) {
            $index = $this->indexFactory->createShopIndex($context->getShop(), CategoryMapping::TYPE);
            $params = [
                'index' => $index->getName(),
                'type' => $index->getType(),
                'body' => $search->toArray()
            ];
        } else{
            $index = $this->indexFactory->createShopIndex($context->getShop());
            $params = [
                'index' => $index->getName(),
                'type' => CategoryMapping::TYPE,
                'body' => $search->toArray()
            ];
        }

        $raw = $this->client->search($params);
//        die("category");

        return $this->createCategoryStructs($raw);
    }

    private function createSearchQuery(SearchTermCondition $condition) {
//        $phoneticField = PhoneticHelper::getField($this->settings->getPhoneticType());
        $boolQuerySearch = new BoolQuery();
        $boolQueryActive = new BoolQuery();
        $boolQuery = new BoolQuery();
        
        $searchfields = [
            "description^4",
            "description.autocomplete",
            "metadescription^2",
            "metadescription.autocomplete",
            "meta_title^2",
            "meta_title.autocomplete",
            "metakeywords^2",
            "metakeywords.autocomplete",
        ];
        $matchfields = [
            "description^4",
            "description.autocomplete",
            "metadescription^2",
            "metadescription.autocomplete",
            "meta_title^2",
            "meta_title.autocomplete",
            "metakeywords^2",
            "metakeywords.autocomplete",
        ];

        $match = new MultiMatchQuery(
                $matchfields,
                $condition->getTerm(),
                ["type" => "best_fields",'minimum_should_match' => '50%']
        );
        $fuzzy = new MultiMatchQuery(
                $searchfields,
                $condition->getTerm(),
                ["type" => "best_fields", 'fuzziness' => 'AUTO','minimum_should_match' => '50%']
        );
        $prefix = new MultiMatchQuery(
                $searchfields,
                $condition->getTerm(),
                ["type" => "phrase_prefix"]
        );
        $active = new TermQuery('active', true);
                
        $boolQuerySearch->add($fuzzy, BoolQuery::SHOULD);
        $boolQuerySearch->add($prefix, BoolQuery::SHOULD);
        $boolQuerySearch->add($match, BoolQuery::SHOULD);
        
        $boolQueryActive->add($active, BoolQuery::MUST);
        
        $boolQuery->add($boolQuerySearch, BoolQuery::MUST);
        $boolQuery->add($boolQueryActive, BoolQuery::MUST);

        return $boolQuery;
    }

    /**
     * @param $raw
     * @return array
     */
    private function createCategoryStructs($raw) {
        $result = [];
        foreach ($raw['hits']['hits'] as $hit) {
            $source = $hit['_source'];

            $category = new Category($source['id'], $source['description']);
            if ($source['blog'] == false) {
                $blog = false;
            } else {
                $blog = true;
            }
            $category->setBlog($blog);
            $result[] = $category;
        }
        return $result;
    }

}
