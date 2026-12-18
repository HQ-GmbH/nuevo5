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
use Shopware\Bundle\ESIndexingBundle\IndexFactoryInterface;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductSearchInterface;
use Shopware\Bundle\StoreFrontBundle\Struct;
use Shopware\Bundle\StoreFrontBundle\Struct\ProductContextInterface;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Supplier\Struct\Supplier;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Supplier\SupplierMapping;
use HQGmbHEnterpriseSearch\Components\SettingProviderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Description of SupplierSearch
 *
 * @author christopher
 */
class SupplierSearch implements ProductSearchInterface {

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
            $supplier = $this->searchSupplier($criteria, $context);
            if ($result->hasAttribute('swag_elastic_search')) {
                $attr = $result->getAttribute('swag_elastic_search');
                $attr->set('supplier', $supplier);
            } else {
                $result->addAttribute('swag_elastic_search', new Struct\Attribute(['supplier' => $supplier]));
            }
        }
//        die("category");
        return $result;
    }

    private function searchSupplier(Criteria $criteria, ProductContextInterface $context) {

        /* @var $condition SearchTermCondition */
        $condition = $criteria->getCondition('search');
        $query = $this->createSearchQuery($condition);

        if (class_exists("Shopware\Bundle\ESIndexingBundle\EsSearch")) {
            $search = new \Shopware\Bundle\ESIndexingBundle\EsSearch();
        } else{
            $search = new \ONGR\ElasticsearchDSL\Search();
        }
        $search->addQuery($query);
        $search->setFrom(0)->setSize($this->settings->getManufacturerMaxItems());

        if (version_compare($this->container->getParameter('shopware.release.version'), "5.5", '>=')) {
            $index = $this->indexFactory->createShopIndex($context->getShop(), SupplierMapping::TYPE);
            $params = [
                'index' => $index->getName(),
                'type' => $index->getType(),
                'body' => $search->toArray()
            ];
        } else{
            $index = $this->indexFactory->createShopIndex($context->getShop());
            $params = [
                'index' => $index->getName(),
                'type' => SupplierMapping::TYPE,
                'body' => $search->toArray()
            ];
        }
        $raw = $this->client->search($params);

        return $this->createSupplierStructs($raw);
    }

    private function createSearchQuery(SearchTermCondition $condition) {
        $boolQuery = new BoolQuery();
        $fields = [
            "description^4",
            "description.autocomplete",
            "name^2",
            "name.autocomplete",
            "meta_description^2",
            "meta_description.autocomplete",
            "meta_title^2",
            "meta_title.autocomplete",
            "meta_keywords^2",
            "meta_keywords.autocomplete",
        ];

        $match = new MultiMatchQuery(
                $fields,
                $condition->getTerm(),
                ["type" => "best_fields",'minimum_should_match' => '50%']
        );
        $fuzzy = new MultiMatchQuery(
                $fields,
                $condition->getTerm(),
                ["type" => "best_fields", 'fuzziness' => 'AUTO','minimum_should_match' => '50%']
        );
        $prefix = new MultiMatchQuery(
                $fields,
                $condition->getTerm(),
                ["type" => "phrase_prefix"]
        );

        $boolQuery->add($fuzzy, BoolQuery::SHOULD);
        $boolQuery->add($prefix, BoolQuery::SHOULD);
        $boolQuery->add($match, BoolQuery::SHOULD);

        return $boolQuery;
    }

    /**
     * @param $raw
     * @return array
     */
    private function createSupplierStructs($raw) {
        $result = [];
        foreach ($raw['hits']['hits'] as $hit) {
            $source = $hit['_source'];

            $category = new Supplier($source['id'], $source['name']);
            $category->setImg($source['img']);

            $result[] = $category;
        }
        return $result;
    }

}
