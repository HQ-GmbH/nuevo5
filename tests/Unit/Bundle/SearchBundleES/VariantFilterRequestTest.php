<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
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

declare(strict_types=1);

namespace Shopware\Tests\Unit\Bundle\SearchBundleES;

use Nuevo5\Components\Emotion\InStockCondition;
use Nuevo5\Components\Emotion\InStockSearchHandler;
use ONGR\ElasticsearchDSL\Search;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\AttributeBundle\Service\ConfigurationStruct;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\SearchBundle\Condition\IsAvailableCondition;
use Shopware\Bundle\SearchBundle\Condition\MainVariantCondition;
use Shopware\Bundle\SearchBundle\Condition\ProductAttributeCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Facet\ProductAttributeFacet;
use Shopware\Bundle\SearchBundle\Facet\VariantFacet;
use Shopware\Bundle\SearchBundle\Facet\VoteAverageFacet;
use Shopware\Bundle\SearchBundleDBAL\VariantHelperInterface;
use Shopware\Bundle\SearchBundleES\ConditionHandler\IsAvailableConditionHandler;
use Shopware\Bundle\SearchBundleES\ConditionHandler\MainVariantConditionHandler;
use Shopware\Bundle\SearchBundleES\ConditionHandler\ProductAttributeConditionHandler;
use Shopware\Bundle\SearchBundleES\FacetHandler\ProductAttributeFacetHandler;
use Shopware\Bundle\SearchBundleES\FacetHandler\VoteAverageFacetHandler;
use Shopware\Bundle\SearchBundleES\VariantListing;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\QueryAliasMapper;
use Shopware_Components_Config;
use Shopware_Components_Snippet_Manager;

/**
 * Requests to the search server that have to find the same as the database search. Whether they do is the job of
 * SearchServerComparisonTest, which needs a running search server.
 */
class VariantFilterRequestTest extends TestCase
{
    private const INDEXED = ['exists' => ['field' => 'listing.inStock']];

    /**
     * NULL is neither "unequal" nor "not in" in the database, and a text has to be compared as a whole.
     */
    public function testAttributeWithoutValue(): void
    {
        $handler = new ProductAttributeConditionHandler($this->attributes('string'));
        foreach (['!=' => ['term' => ['attributes.core.attr1.raw' => 'a b']], 'NOT IN' => ['terms' => ['attributes.core.attr1.raw' => ['a b']]]] as $operator => $excluded) {
            $search = new Search();
            $condition = new ProductAttributeCondition('attr1', $operator, $operator === '!=' ? 'a b' : ['a b']);
            $handler->handleFilter($condition, new Criteria(), $search, static::createStub(ShopContextInterface::class));
            $query = $search->toArray()['query'];
            static::assertSame(
                ['bool' => ['filter' => [['exists' => ['field' => 'attributes.core.attr1.raw']]], 'must_not' => [$excluded]]],
                $query['bool']['filter'][0]
            );
        }
    }

    /**
     * Empty and "0" are no "yes".
     */
    public function testYesNoFacet(): void
    {
        $empty = [
            'string' => ['terms' => ['attributes.core.attr1.raw' => ['', '0']]],
            'long' => ['term' => ['attributes.core.attr1' => 0]],
        ];
        foreach ($empty as $type => $query) {
            $facet = new ProductAttributeFacet('attr1', ProductAttributeFacet::MODE_BOOLEAN_RESULT, 'attr1', 'Attribute');
            $search = new Search();
            (new ProductAttributeFacetHandler($this->attributes($type), $this->variantListing()))->handle($facet, new Criteria(), $search, static::createStub(ShopContextInterface::class));
            static::assertSame([$query], $search->toArray()['aggregations'][$facet->getName()]['filter']['bool']['must_not']);
        }
    }

    public function testMoreThanTenAverageRatings(): void
    {
        $search = new Search();
        $handler = new VoteAverageFacetHandler(static::createStub(Shopware_Components_Snippet_Manager::class), static::createStub(QueryAliasMapper::class), $this->variantListing());
        $handler->handle(new VoteAverageFacet(), new Criteria(), $search, static::createStub(ShopContextInterface::class));
        static::assertGreaterThan(10, $search->toArray()['aggregations']['vote_average']['terms']['size']);
    }

    /**
     * All filter values: a product with a sold out main variant still counts.
     */
    public function testAvailableVariantsDoNotRestrictAllFilterValues(): void
    {
        $criteria = new Criteria();
        $criteria->setGeneratePartialFacets(false);
        $criteria->addCondition(new VariantCondition([13], true, 6));
        $search = new Search();
        (new IsAvailableConditionHandler($this->variantListing()))->handleFilter(new IsAvailableCondition(), $criteria, $search, static::createStub(ShopContextInterface::class));
        $request = $search->toArray();
        static::assertStringNotContainsString('listing.variantAvailable', json_encode($request['query'], JSON_THROW_ON_ERROR));
        static::assertStringContainsString('listing.variantAvailable', json_encode($request['post_filter'], JSON_THROW_ON_ERROR));
    }

    /**
     * "Only available articles" of a shopping world is about the article: it applies without the shop setting as well and
     * leaves the choice of the variant to the index.
     */
    public function testInStockConditionOfShoppingWorlds(): void
    {
        $listing = $this->variantListing(false);
        $criteria = new Criteria();
        $criteria->addCondition(new VariantCondition([13], true, 6));
        static::assertFalse($listing->needsSelection($criteria));
        $state = $listing->getState($criteria);
        $criteria->addBaseCondition(new InStockCondition());
        static::assertSame([false, $state], [$listing->needsSelection($criteria), $listing->getState($criteria)]);

        $handler = new InStockSearchHandler();
        static::assertSame([true, false], [$handler->supports(new InStockCondition()), $handler->supports(new IsAvailableCondition())]);
        $search = new Search();
        $handler->handleFilter(new InStockCondition(), $criteria, $search, static::createStub(ShopContextInterface::class));
        static::assertSame(['bool' => ['filter' => [['term' => ['hasAvailableVariant' => true]]]]], $search->toArray()['query']);
    }

    /**
     * Until the index is rebuilt only the variants together have all options for the filter values.
     */
    public function testOlderIndexKeepsVariantsForFilterValues(): void
    {
        $search = new Search();
        (new MainVariantConditionHandler($this->variantListing()))->handleFilter(new MainVariantCondition(), new Criteria(), $search, static::createStub(ShopContextInterface::class));
        $request = $search->toArray();
        static::assertStringContainsString(json_encode(['must_not' => [self::INDEXED]], JSON_THROW_ON_ERROR), json_encode($request['query'], JSON_THROW_ON_ERROR));
        static::assertStringContainsString('isMainVariant', json_encode($request['post_filter'], JSON_THROW_ON_ERROR));
    }

    private function attributes(string $type): CrudServiceInterface
    {
        $attribute = static::createStub(ConfigurationStruct::class);
        $attribute->method('getElasticSearchType')->willReturn(['type' => $type]);
        $attribute->method('getColumnType')->willReturn($type);
        $service = static::createStub(CrudServiceInterface::class);
        $service->method('get')->willReturn($attribute);

        return $service;
    }

    private function variantListing(bool $hideNoInStock = true): VariantListing
    {
        $helper = static::createStub(VariantHelperInterface::class);
        $helper->method('getVariantFacet')->willReturn(new VariantFacet([6, 7], [6]));
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturn($hideNoInStock);

        return new VariantListing($helper, $config);
    }
}
