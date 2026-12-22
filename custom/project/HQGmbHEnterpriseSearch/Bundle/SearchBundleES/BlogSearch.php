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

use Doctrine\DBAL\Connection;
use Elasticsearch\Client;
use Nuevo5\Components\Blog\BlogVisibility;
use ONGR\ElasticsearchDSL\Query\FullText\MultiMatchQuery;
use ONGR\ElasticsearchDSL\Query\Compound\BoolQuery;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery;
use Shopware\Bundle\ESIndexingBundle\IndexFactoryInterface;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductSearchInterface;
use Shopware\Bundle\StoreFrontBundle\Struct;
use Shopware\Bundle\StoreFrontBundle\Struct\ProductContextInterface;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Blog\Struct\Blog;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\Blog\BlogMapping;
use HQGmbHEnterpriseSearch\Components\SettingProviderInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
/**
 * Description of SupplierSearch
 *
 * @author HQ GmbH
 */
class BlogSearch implements ProductSearchInterface {

    /**
     * Additional hits that replace those the shop does not show
     */
    private const RESERVE = 50;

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
     * @var \HQGmbHEnterpriseSearch\Models\Settings
     */
    private $settings;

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
            $blog = $this->searchBlog($criteria, $context);
            if($result->hasAttribute('swag_elastic_search')){
                $attr = $result->getAttribute('swag_elastic_search');
                $attr->set('blog', $blog);
            }else{
                $result->addAttribute('swag_elastic_search', new Struct\Attribute(['blog' => $blog]));
            }                        
        }
//        die("blogsearch");
        return $result;
    }
    
    private function searchBlog(Criteria $criteria, ProductContextInterface $context){
        
        /*@var $condition SearchTermCondition*/
        $condition = $criteria->getCondition('search');
        $query = $this->createSearchQuery($condition);
        
        $search = new \Shopware\Bundle\ESIndexingBundle\EsSearch();
        $search->addQuery($query);
        $maxItems = (int) $this->settings->getBlogMaxItems();
        $search->setFrom(0)->setSize($maxItems > 0 ? $maxItems + self::RESERVE : 0);
        
        $index = $this->indexFactory->createShopIndex($context->getShop(), BlogMapping::TYPE);
        $params = [
            'index' => $index->getName(),
            'body' => $search->toArray(),
        ];
        $raw = $this->client->search($params);
       
        return \array_slice($this->filterVisible($this->createBlogStructs($raw), $context), 0, $maxItems);
    }

    /**
     * The index knows neither display date nor shop and customer group
     *
     * @param list<Blog> $blogs
     *
     * @return list<Blog>
     */
    private function filterVisible(array $blogs, ProductContextInterface $context): array
    {
        $ids = array_map(static fn (Blog $blog): int => (int) $blog->getId(), $blogs);
        $visible = BlogVisibility::visibleIds($this->container->get(Connection::class), $ids, $context);

        return array_values(array_filter($blogs, static fn (Blog $blog): bool => \in_array((int) $blog->getId(), $visible, true)));
    }

    private function createSearchQuery(SearchTermCondition $condition)
    {
        $boolQuerySearch = new BoolQuery();
        $boolQueryActive = new BoolQuery();
        $boolQuery = new BoolQuery();
        $fields = [
            "description^2",
            "description.autocomplete",
            "title^4",
            "title.autocomplete",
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
    private function createBlogStructs($raw)
    {
        $result = [];
        foreach ($raw['hits']['hits'] as $hit) {
            $source = $hit['_source'];

            $blog = new Blog($source['id'], $source['title']);
            $blog->setCategory($source['category']);
            $blog->setCategoryId($source['categoryid']);
            
            $result[] = $blog;
        }
        return $result;
    }
    
}
