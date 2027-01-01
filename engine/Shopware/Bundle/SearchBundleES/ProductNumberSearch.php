<?php

/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\SearchBundleES;

use Elasticsearch\Client;
use Exception;
use ONGR\ElasticsearchDSL\Sort\FieldSort;
use Shopware\Bundle\ESIndexingBundle\EsSearch;
use Shopware\Bundle\ESIndexingBundle\IndexFactoryInterface;
use Shopware\Bundle\ESIndexingBundle\Product\ProductMapping;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundle\FacetInterface;
use Shopware\Bundle\SearchBundle\ProductNumberSearchInterface;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\StoreFrontBundle\Struct\Attribute;
use Shopware\Bundle\StoreFrontBundle\Struct\BaseProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

class ProductNumberSearch implements ProductNumberSearchInterface
{
    /**
     * Values of the search server for a setting or request that names none
     */
    private const DEFAULT_RESULT_WINDOW = 10000;
    private const DEFAULT_SIZE = 10;

    /**
     * @var Client
     */
    private $client;

    /**
     * @var IndexFactoryInterface
     */
    private $indexFactory;

    /**
     * @var HandlerRegistry
     */
    private $handlerRegistry;

    private ?VariantSelector $variantSelector;

    private int $maxResultWindow;

    public function __construct(
        Client $client,
        IndexFactoryInterface $indexFactory,
        HandlerRegistry $handlerRegistry,
        ?VariantSelector $variantSelector = null,
        int|string|null $maxResultWindow = null
    ) {
        $this->client = $client;
        $this->indexFactory = $indexFactory;
        $this->handlerRegistry = $handlerRegistry;
        $this->variantSelector = $variantSelector;
        $this->maxResultWindow = (int) $maxResultWindow ?: self::DEFAULT_RESULT_WINDOW;
    }

    /**
     * {@inheritdoc}
     */
    public function search(Criteria $criteria, ShopContextInterface $context)
    {
        $search = $this->buildSearch($criteria, $context);
        $index = $this->indexFactory->createShopIndex($context->getShop(), ProductMapping::TYPE);
        $this->variantSelector?->select($index->getName(), $search, $criteria);

        $arguments = [
            'index' => $index->getName(),
            'body' => $search->toArray(),
            'rest_total_hits_as_int' => true,
            'track_total_hits' => true,
        ];

        $data = $this->client->search($arguments);

        $products = $this->createProducts($data);

        $result = new ProductNumberSearchResult(
            $products,
            $data['hits']['total'],
            []
        );

        if (isset($data['hits']['max_score'])) {
            $result->addAttribute('elastic_search', new Attribute(['max_score' => $data['hits']['max_score']]));
        }

        foreach ($this->handlerRegistry->getHandlers() as $handler) {
            if (!($handler instanceof ResultHydratorInterface)) {
                continue;
            }
            $handler->hydrate($data, $result, $criteria, $context);
        }

        $facets = $this->sortFacets($criteria, $result);

        return new ProductNumberSearchResult(
            $products,
            $data['hits']['total'],
            $facets,
            $result->getAttributes()
        );
    }

    private function buildSearch(Criteria $criteria, ShopContextInterface $context): EsSearch
    {
        $search = new EsSearch();

        $this->addConditions($criteria, $context, $search);
        $this->addCriteriaParts($criteria, $context, $search, $criteria->getSortings());
        $this->addCriteriaParts($criteria, $context, $search, $criteria->getFacets());

        $this->addRange($criteria, $search);

        $this->addLastSorting($criteria, $search);

        return $search;
    }

    /**
     * The search server refuses to go further than the setting "index.max_result_window" of the index. Products behind
     * it cannot be read, so their pages are empty as those behind the last product; total and facets stay.
     */
    private function addRange(Criteria $criteria, EsSearch $search): void
    {
        $offset = $criteria->getOffset();
        $limit = $criteria->getLimit();

        if ($offset >= $this->maxResultWindow) {
            $offset = 0;
            $limit = 0;
        } elseif ($offset > 0) {
            $limit = min($limit ?? self::DEFAULT_SIZE, $this->maxResultWindow - $offset);
        }

        if ($offset !== null) {
            $search->setFrom($offset);
        }
        if ($limit !== null) {
            $search->setSize($limit);
        }
    }

    /**
     * Decides between products the sortings treat alike, so that every page has each product once. As in the database
     * search it is the id of the variant: expanded variants share the id of the product. Without a sorting the product
     * comes first, because the sitemap continues after the last id it has seen (LastProductIdCondition).
     */
    private function addLastSorting(Criteria $criteria, EsSearch $search): void
    {
        if ($criteria->getSortings() === []) {
            $search->addSort(new FieldSort('id', 'asc'));
        }
        $search->addSort(new FieldSort('variantId', 'asc'));
    }

    /**
     * @param CriteriaPartInterface[] $criteriaParts
     */
    private function addCriteriaParts(
        Criteria $criteria,
        ShopContextInterface $context,
        EsSearch $search,
        array $criteriaParts
    ) {
        foreach ($criteriaParts as $criteriaPart) {
            $handler = $this->handlerRegistry->getHandler($criteriaPart);

            $handler->handle($criteriaPart, $criteria, $search, $context);
        }
    }

    /**
     * @param array[] $data
     *
     * @return \Shopware\Bundle\StoreFrontBundle\Struct\BaseProduct[]
     */
    private function createProducts(array $data): array
    {
        $products = [];
        foreach ($data['hits']['hits'] as $row) {
            $source = $row['_source'];

            $product = new BaseProduct(
                (int) $source['id'],
                (int) $source['variantId'],
                $source['number']
            );

            $product->addAttribute(
                'elastic_search',
                new Attribute(array_merge(
                    $row['_source'],
                    ['score' => $row['_score']]
                ))
            );

            $products[$product->getNumber()] = $product;
        }

        return $products;
    }

    private function addConditions(
        Criteria $criteria,
        ShopContextInterface $context,
        EsSearch $search
    ): void {
        foreach ($criteria->getBaseConditions() as $condition) {
            $handler = $this->handlerRegistry->getHandler($condition);

            if ($handler instanceof PartialConditionHandlerInterface) {
                $handler->handleFilter($condition, $criteria, $search, $context);
            } else {
                trigger_error(sprintf("Condition handler %s doesn't support new filter mode. Class has to implement \\Shopware\\Bundle\\SearchBundleES\\PartialConditionHandlerInterface.", \get_class($handler)), E_USER_DEPRECATED);
                $handler->handle($condition, $criteria, $search, $context);
            }
        }

        foreach ($criteria->getUserConditions() as $criteriaPart) {
            $handler = $this->handlerRegistry->getHandler($criteriaPart);

            // Trigger error when new interface isn't implemented
            if (!$handler instanceof PartialConditionHandlerInterface) {
                trigger_error(sprintf('Condition handler "%s" doesn\'t support new filter mode. Class has to implement "%s".', \get_class($handler), PartialConditionHandlerInterface::class), E_USER_DEPRECATED);
            }

            // Filter mode active and handler doesn't supports the filter mode?
            if (!$handler instanceof PartialConditionHandlerInterface && $criteria->generatePartialFacets()) {
                throw new Exception(sprintf('New filter mode activated, handler class %s doesn\'t support this mode', \get_class($handler)));
            }

            // Filter mode active and handler supports new filter mode?
            if ($handler instanceof PartialConditionHandlerInterface && $criteria->generatePartialFacets()) {
                $handler->handleFilter($criteriaPart, $criteria, $search, $context);
                continue;
            }

            // Old filter mode activated and implements new interface?
            if ($handler instanceof PartialConditionHandlerInterface) {
                $handler->handlePostFilter($criteriaPart, $criteria, $search, $context);
            } else {
                $handler->handle($criteriaPart, $criteria, $search, $context);
            }
        }
    }

    private function sortFacets(Criteria $criteria, ProductNumberSearchResult $result): array
    {
        $sorting = array_map(function (FacetInterface $facet) {
            return $facet->getName();
        }, $criteria->getFacets());

        $sorting = array_flip(array_values($sorting));

        $sortedFacets = [];

        foreach ($result->getFacets() as $facetResult) {
            if (\array_key_exists($facetResult->getFacetName(), $sorting)) {
                $position = $sorting[$facetResult->getFacetName()];
            } else {
                $position = \count($sorting) + \count($sortedFacets) + 1;
            }

            $sortedFacets[$position] = $facetResult;
        }

        ksort($sortedFacets, SORT_NUMERIC);

        return $sortedFacets;
    }
}
