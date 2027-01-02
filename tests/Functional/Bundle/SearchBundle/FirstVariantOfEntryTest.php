<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Functional\Bundle\SearchBundle;

use ArrayObject;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Nuevo5\Components\DeliveryTime\DeliveryTimeKey;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\HasPseudoPriceCondition;
use Shopware\Bundle\SearchBundle\Condition\ImmediateDeliveryCondition;
use Shopware\Bundle\SearchBundle\Condition\PriceCondition;
use Shopware\Bundle\SearchBundle\Condition\ProductAttributeCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\Condition\WeightCondition;
use Shopware\Bundle\SearchBundle\Condition\WidthCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting;
use Shopware\Bundle\SearchBundle\Sorting\PriceSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductAttributeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNumberSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductStockSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface;
use Shopware\Bundle\SearchBundleDBAL\ConditionHandlerInterface;
use Shopware\Bundle\SearchBundleDBAL\ListingPriceHelper;
use Shopware\Bundle\SearchBundleDBAL\ListingPriceSwitcher;
use Shopware\Bundle\SearchBundleDBAL\ListingPriceTableInterface;
use Shopware\Bundle\SearchBundleDBAL\ProductNumberSearch;
use Shopware\Bundle\SearchBundleDBAL\QueryBuilder;
use Shopware\Bundle\SearchBundleDBAL\QueryBuilderFactory;
use Shopware\Bundle\SearchBundleDBAL\SortingHandler\PriceSortingHandler;
use Shopware\Bundle\SearchBundleDBAL\SortingHandlerInterface;
use Shopware\Bundle\SearchBundleDBAL\VariantHelper;
use Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\FieldHelper;
use Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\Hydrator\CustomListingHydrator;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\BaseProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;
use Symfony\Component\DependencyInjection\Container as SymfonyContainer;

/**
 * Every entry of a list shows the variant with the lowest id that meets all filters, whatever database the shop uses and
 * in which order it reads the tables. The search server is compared with that in SearchServerComparisonTest.
 */
class FirstVariantOfEntryTest extends TestCase
{
    private const COLOR = 6;
    private const SIZE = 7;
    private const AVAILABLE = 'variant.laststock * variant.instock >= variant.laststock * variant.minpurchase';

    private mixed $originalHideNoInStock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalHideNoInStock = $this->getContainer()->get('config')->get('hideNoInStock');
        $connection = $this->getContainer()->get(Connection::class);
        $connection->executeStatement("UPDATE s_articles_attributes SET attr1 = IF(MOD(articledetailsID, 3) = 0, 'n5-a', 'n5-b')");
        $connection->executeStatement('UPDATE s_articles_details SET instock = CAST(MOD(id * 13, 50) AS SIGNED) - 5, laststock = IF(MOD(id, 7) < 3, 1, 0), minpurchase = 1');
        $connection->executeStatement('UPDATE s_articles_details SET instock = 0 WHERE MOD(id, 7) < 2');
        $connection->executeStatement("UPDATE s_articles_attributes SET attr2 = IF(MOD(articledetailsID, 5) = 0, NULL, CONCAT('n5-', MOD(articledetailsID * 11, 17)))");
        $connection->executeStatement("UPDATE s_articles_details SET shippingtime = CONCAT(1 + MOD(id * 7, 12), IF(MOD(id, 4) = 0, ' Wochen', '')), releasedate = NULL, weight = MOD(id * 17, 30), width = MOD(id * 23, 40)");
        $connection->executeStatement('UPDATE s_articles_prices SET price = 10 + MOD(articledetailsID * 7, 5), pseudoprice = 30');
    }

    protected function tearDown(): void
    {
        $this->setConfig('hideNoInStock', $this->originalHideNoInStock);
        parent::tearDown();
    }

    /**
     * @return array<string, array{bool, bool, list<ConditionInterface>, string}>
     */
    public static function filters(): array
    {
        $attribute = new ProductAttributeCondition('attr1', '=', 'n5-a');
        $price = new PriceCondition(0.01, 1000.0);
        $anyVariant = [$attribute, new ImmediateDeliveryCondition(), new WeightCondition(0.0, 20.0), new WidthCondition(0.0, 20.0)];
        $filters = [];
        foreach ([[false, false], [false, true], [true, false], [true, true]] as [$expand, $hide]) {
            $name = ($expand ? 'colour expanded' : 'products') . ($hide ? ', sold out hidden' : '');
            $whereAnyVariant = "attribute.attr1 = 'n5-a' AND " . ($expand ? 'variant.instock >= variant.minpurchase AND ' : '')
                . 'EXISTS (SELECT 1 FROM s_articles_details anyVariant WHERE anyVariant.articleID = product.id AND anyVariant.active = 1 AND anyVariant.weight <= 20 AND anyVariant.width <= 20' . ($expand ? '' : ' AND anyVariant.instock >= anyVariant.minpurchase') . ')';
            $filters[$name . ', options'] = [$expand, $hide, [self::lastVariantFirst()], '1 = 1'];
            $filters[$name . ', options, attribute'] = [$expand, $hide, [self::lastVariantFirst(), $attribute], "attribute.attr1 = 'n5-a'"];
            // With a condition of a plugin they are joins, without one a sub query
            $filters[$name . ', options, attribute, conditions of any variant'] = [$expand, $hide, $anyVariant, $whereAnyVariant];
            $filters[$name . ', options, attribute, conditions of any variant and of a plugin'] = [$expand, $hide, [self::lastVariantFirst(), ...$anyVariant], $whereAnyVariant];
            $filters[$name . ', options, attribute, price'] = [$expand, $hide, [self::lastVariantFirst(), $attribute, $price, new HasPseudoPriceCondition()], "attribute.attr1 = 'n5-a'"];
        }

        return $filters;
    }

    /**
     * @param list<ConditionInterface> $conditions
     */
    #[DataProvider('filters')]
    public function testLowestIdWhateverTheDatabaseReadsFirst(bool $expand, bool $hideSoldOut, array $conditions, string $where): void
    {
        $container = $this->getContainer();
        $connection = $container->get(Connection::class);
        $this->setConfig('hideNoInStock', $hideSoldOut);
        $context = $container->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK');
        $categoryId = $context->getShop()->getCategory()->getId();
        $options = static fn (int $group): array => array_map(intval(...), $connection->fetchFirstColumn('SELECT id FROM s_article_configurator_options WHERE group_id = ? ORDER BY id', [$group]));
        $colors = $options(self::COLOR);
        $sizes = \array_slice($options(self::SIZE), 1);
        $search = $this->createSearchWithLastVariantFirst();

        foreach ([null, new PriceSorting(), new ProductStockSorting(SortingInterface::SORT_DESC), new ProductNumberSorting(SortingInterface::SORT_DESC), new ProductAttributeSorting('attr2', SortingInterface::SORT_DESC), new DeliveryTimeSorting()] as $sorting) {
            $criteria = $container->get(StoreFrontCriteriaFactoryInterface::class)->createBaseCriteria([$categoryId], $context);
            foreach ([new VariantCondition($colors, $expand, self::COLOR), new VariantCondition($sizes, false, self::SIZE), ...$conditions] as $condition) {
                $criteria->addCondition($condition);
            }
            if ($sorting !== null) {
                $criteria->addSorting($sorting);
            }
            $result = $search->search($criteria->offset(0)->limit(1000), $context);
            $found = array_values(array_map(static fn (BaseProduct $product): int => $product->getVariantId(), $result->getProducts()));

            // Products without single variants are hidden if all variants are sold out; only the prices of the list leave
            // out every sold out variant
            $onlyAvailable = $hideSoldOut && ($expand || $sorting instanceof PriceSorting || \in_array(PriceCondition::class, array_map(get_class(...), $conditions), true));
            $expected = array_map(intval(...), $connection->fetchFirstColumn(
                'SELECT MIN(variant.id)
                   FROM s_articles product
                   INNER JOIN s_articles_details variant ON variant.articleID = product.id AND variant.active = 1
                   INNER JOIN s_articles_attributes attribute ON attribute.articledetailsID = variant.id
                   INNER JOIN s_article_configurator_option_relations color ON color.article_id = variant.id AND color.option_id IN (' . implode(', ', $colors) . ')
                   INNER JOIN s_article_configurator_option_relations size ON size.article_id = variant.id AND size.option_id IN (' . implode(', ', $sizes) . ')
                  WHERE product.active = 1 AND ' . $where . ($onlyAvailable ? ' AND ' . self::AVAILABLE : '') . '
                    AND product.id IN (SELECT articleID FROM s_articles_categories_ro WHERE categoryID = ?)
                  GROUP BY product.id' . ($expand ? ', color.option_id' : ''),
                [$categoryId]
            ));
            static::assertGreaterThan(3, \count($expected));
            static::assertEqualsCanonicalizing($expected, $found, $sorting === null ? 'no sorting' : $sorting::class);
            static::assertSame(\count($expected), $result->getTotalCount());
            $this->assertOrder($sorting, $found);
        }
    }

    public function testSortingOfPluginUsesShownVariant(): void
    {
        $sorting = new class() implements SortingInterface {
            public function getName()
            {
                return 'stock_of_plugin';
            }
        };
        $handler = new class() implements SortingHandlerInterface {
            public function supportsSorting(SortingInterface $sorting)
            {
                return $sorting->getName() === 'stock_of_plugin';
            }

            public function generateSorting(SortingInterface $sorting, QueryBuilder $query, ShopContextInterface $context)
            {
                Assert::assertFalse($query->hasState(QueryBuilder::SHOWS_FIRST_OF_GROUP), 'The query of a plugin has to contain only the shown variants.');
                $query->addOrderBy('variant.instock', SortingInterface::SORT_DESC);
            }
        };
        foreach ([false, true] as $expand) {
            $products = $this->searchColors($this->createSearchWithLastVariantFirst([], [$handler]), $expand, [self::lastVariantFirst()], $sorting);
            $found = array_keys($products);
            static::assertEqualsCanonicalizing($this->getFirstVariants($expand, '1 = 1'), $found);
            static::assertSame($this->sortVariants($found, 'variant.instock DESC'), $found);
        }
    }

    public function testSelectionOfPluginUsesShownVariant(): void
    {
        $condition = new class() implements ConditionInterface {
            public function getName()
            {
                return 'stock_of_plugin';
            }
        };
        $handler = new class() implements ConditionHandlerInterface {
            public function supportsCondition(ConditionInterface $condition)
            {
                return $condition->getName() === 'stock_of_plugin';
            }

            public function generateCondition(ConditionInterface $condition, QueryBuilder $query, ShopContextInterface $context)
            {
                $query->andWhere('variant.instock > 5');
                $query->addSelect('variant.instock AS stock_of_plugin');
            }
        };
        $connection = $this->getContainer()->get(Connection::class);
        foreach ([false, true] as $expand) {
            $products = $this->searchColors($this->createSearchWithLastVariantFirst([$handler]), $expand, [self::lastVariantFirst(), $condition], new ProductNumberSorting());
            static::assertEqualsCanonicalizing($this->getFirstVariants($expand, 'variant.instock > 5'), array_keys($products));
            foreach ($products as $variantId => $product) {
                static::assertEquals($connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$variantId]), $product->getAttribute('search')?->get('stock_of_plugin'));
            }
        }
    }

    /**
     * A condition of a plugin sorts or filters the finished entries itself.
     */
    #[DataProvider('ordersOfConditions')]
    public function testOrderAndHavingOfPluginUseShownVariant(string $having, string $order, bool $oneQuery, ?SortingInterface $sorting = null): void
    {
        $condition = new class() implements ConditionInterface {
            public function getName()
            {
                return 'order_of_plugin';
            }
        };
        $handler = new class($having, $order) implements ConditionHandlerInterface {
            /**
             * @var list<QueryBuilder>
             */
            public array $queries = [];

            public function __construct(private readonly string $having, private readonly string $order)
            {
            }

            public function supportsCondition(ConditionInterface $condition)
            {
                return $condition->getName() === 'order_of_plugin';
            }

            public function generateCondition(ConditionInterface $condition, QueryBuilder $query, ShopContextInterface $context)
            {
                $this->queries[] = $query;
                if ($this->having !== '') {
                    $query->andHaving($this->having);
                }
                if ($this->order !== '') {
                    $query->addOrderBy($this->order, 'DESC');
                }
            }
        };
        $sortingHandler = new class() implements SortingHandlerInterface {
            public function supportsSorting(SortingInterface $sorting)
            {
                return $sorting->getName() === 'stock_of_plugin';
            }

            public function generateSorting(SortingInterface $sorting, QueryBuilder $query, ShopContextInterface $context)
            {
                $query->addOrderBy('variant.instock', SortingInterface::SORT_DESC);
            }
        };
        foreach ([false, true] as $expand) {
            $handler->queries = [];
            $products = $this->searchColors($this->createSearchWithLastVariantFirst([$handler], [$sortingHandler]), $expand, [self::lastVariantFirst(), $condition], $sorting ?? new ProductNumberSorting());
            static::assertCount($oneQuery ? 1 : ($sorting === null ? 3 : 2), $handler->queries);
            $found = array_keys($products);
            $expected = $this->getFirstVariants($expand, '1 = 1', str_starts_with($having, 'COUNT') ? $having : '1 = 1');
            if ($having === 'MOD(variant.id, 2) = 1') {
                $expected = array_values(array_filter($expected, static fn (int $id): bool => $id % 2 === 1));
            }
            static::assertNotEmpty($expected);
            static::assertEqualsCanonicalizing($expected, $found);
            if (!$oneQuery && ($order !== '' || $sorting !== null)) {
                static::assertSame($this->sortVariants($found, 'variant.instock DESC, variant.ordernumber'), $found);
            }
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool, 3?: SortingInterface}>
     */
    public static function ordersOfConditions(): array
    {
        return [
            'HAVING with the variant' => ['MOD(variant.id, 2) = 1', '', false],
            'ORDER BY with the variant' => ['', 'variant.instock', false],
            'column without table' => ['', 'instock', false],
            'same for all variants' => ["COUNT(DISTINCT variant.id) > 0 AND product.id > 0 AND 'variant.x' <> ''", 'IFNULL(MAX(variant.instock), 0)', true],
            'number of variants, sorting of a plugin' => ['COUNT(DISTINCT variant.id) > 1', '', false, self::sortingOfPlugin()],
        ];
    }

    /**
     * A handler may name its parameters anew at every call, and the query is built from several ones.
     */
    #[DataProvider('expressionsWithParameter')]
    public function testParametersOfPluginWithNewNames(string $having, string $order, string $sortBy): void
    {
        $plugin = new class($having, $order, $sortBy) implements ConditionHandlerInterface, SortingHandlerInterface, ConditionInterface, SortingInterface {
            public bool $withParameters = false;

            private int $number = 0;

            public function __construct(private readonly string $having, private readonly string $order, private readonly string $sortBy)
            {
            }

            public function getName()
            {
                return 'parameters_of_plugin';
            }

            public function supportsCondition(ConditionInterface $condition)
            {
                return $condition === $this;
            }

            public function supportsSorting(SortingInterface $sorting)
            {
                return $sorting === $this;
            }

            public function generateCondition(ConditionInterface $condition, QueryBuilder $query, ShopContextInterface $context)
            {
                $query->andWhere($this->fill('MOD(variant.id, 5) <> %s', $query));
                if ($this->having !== '') {
                    $query->andHaving($this->fill($this->having, $query));
                }
                if ($this->order !== '') {
                    $query->addOrderBy($this->fill($this->order, $query), 'DESC');
                }
            }

            public function generateSorting(SortingInterface $sorting, QueryBuilder $query, ShopContextInterface $context)
            {
                $query->addOrderBy($this->fill($this->sortBy, $query), 'DESC');
            }

            private function fill(string $expression, QueryBuilder $query): string
            {
                if (!$this->withParameters) {
                    return sprintf($expression, '2');
                }
                $name = 'ofPlugin' . ++$this->number;
                $query->setParameter($name, 2, ParameterType::INTEGER);

                return sprintf($expression, ':' . $name);
            }
        };
        $search = $this->createSearchWithLastVariantFirst([$plugin], [$plugin]);
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK');
        $find = function (Criteria $criteria, bool $withParameters) use ($plugin, $search, $context): array {
            $plugin->withParameters = $withParameters;

            return array_map(static fn (BaseProduct $product): int => $product->getVariantId(), array_values($search->search(clone $criteria, $context)->getProducts()));
        };
        foreach ([false, true] as $expand) {
            $criteria = (new Criteria())->offset(0)->limit(1000);
            foreach ([new VariantCondition($this->getColors(), $expand, self::COLOR), $plugin, self::lastVariantFirst()] as $condition) {
                $criteria->addCondition($condition);
            }
            $criteria->addSorting($sortBy !== '' ? $plugin : new ProductNumberSorting());
            $expected = $find($criteria, false);
            static::assertNotEmpty($expected);
            static::assertSame($expected, $find($criteria, true));
        }
    }

    /**
     * @return array<string, array{string, string, string}> HAVING and ORDER BY of the condition, sorting
     */
    public static function expressionsWithParameter(): array
    {
        return [
            'ORDER BY' => ['', 'MOD(variant.instock, 7 + %s)', ''],
            'HAVING with the variant' => ['MOD(variant.id, %s) = 1', '', ''],
            'HAVING of the entry' => ['COUNT(DISTINCT variant.id) >= %s', '', ''],
            'sorting' => ['', '', 'MOD(variant.instock, 7 + %s)'],
            'HAVING of the entry, sorting' => ['COUNT(DISTINCT variant.id) >= %s', 'variant.instock * %s', 'variant.width * %s'],
        ];
    }

    /**
     * Filters that any variant may meet are a sub query also with a sorting of a plugin: as joins they would repeat every
     * matching variant as often as the product has variants.
     */
    public function testConditionsOnAnyVariantWithSortingOfPlugin(): void
    {
        $handler = new class() implements SortingHandlerInterface {
            public string $sql = '';

            public function supportsSorting(SortingInterface $sorting)
            {
                return $sorting->getName() === 'stock_of_plugin';
            }

            public function generateSorting(SortingInterface $sorting, QueryBuilder $query, ShopContextInterface $context)
            {
                $this->sql = (clone $query)->select('1')->getSQL();
                $query->addOrderBy('variant.instock', SortingInterface::SORT_DESC);
            }
        };
        $sizes = array_map(intval(...), $this->getContainer()->get(Connection::class)->fetchFirstColumn('SELECT id FROM s_article_configurator_options WHERE group_id = ?', [self::SIZE]));
        $conditions = [new VariantCondition($sizes, false, self::SIZE), new WeightCondition(0.0, 20.0), new WidthCondition(0.0, 20.0)];
        $where = 'EXISTS (SELECT 1 FROM s_articles_details anyVariant WHERE anyVariant.articleID = product.id AND anyVariant.active = 1 AND anyVariant.weight <= 20 AND anyVariant.width <= 20)';
        foreach ([false, true] as $expand) {
            $found = array_keys($this->searchColors($this->createSearchWithLastVariantFirst([], [$handler]), $expand, $conditions, self::sortingOfPlugin()));
            static::assertEqualsCanonicalizing($this->getFirstVariants($expand, $where), $found);
            static::assertSame($this->sortVariants($found, 'variant.instock DESC'), $found);
            static::assertStringContainsString('product.id IN (SELECT product.id', $handler->sql);
        }
    }

    /**
     * A plugin replaces the prices of the list: one price per variant, and only variants with a certain stock.
     */
    #[DataProvider('replacedPrices')]
    public function testReplacedListingPrices(bool $callsParent): void
    {
        $container = $this->getContainer();
        $this->setConfig('hideNoInStock', true);
        $arguments = [$container->get(Connection::class), $container->get(CustomListingHydrator::class), $container->get(FieldHelper::class), $container->get('config'), $container->get(ListingPriceHelper::class)];
        $helper = $callsParent ? new class(...$arguments) extends VariantHelper {
            protected function joinListingPrices(QueryBuilder $query, ShopContextInterface $context, Criteria $criteria): void
            {
                parent::joinListingPrices($query, $context, $criteria);
                $query->andWhere('variant.instock > 5');
            }
        } : new class(...$arguments) extends VariantHelper {
            protected function joinListingPrices(QueryBuilder $query, ShopContextInterface $context, Criteria $criteria): void
            {
                $query->addSelect('listing_price.*');
                $query->innerJoin('variant', '(SELECT articledetailsID, price AS cheapest_price FROM s_articles_prices)', 'listing_price', 'listing_price.articledetailsID = variant.id');
                $query->andWhere('variant.instock > 5');
            }
        };
        $handler = new PriceSortingHandler(new ListingPriceSwitcher($container->get(ListingPriceTableInterface::class), $helper));
        $where = 'variant.instock > 5' . ($callsParent ? ' AND ' . self::AVAILABLE : '');
        foreach ([false, true] as $expand) {
            $products = $this->searchColors($this->createSearchWithLastVariantFirst([], [$handler]), $expand, [self::lastVariantFirst()], new PriceSorting());
            $found = array_keys($products);
            static::assertEqualsCanonicalizing($this->getFirstVariants($expand, $where), $found);
            $shown = array_map(static fn (BaseProduct $product): float => (float) $product->getAttribute('search')?->get('cheapest_price'), array_values($products));
            $sorted = $shown;
            sort($sorted);
            static::assertSame($sorted, $shown);
            foreach ($callsParent ? [] : $found as $position => $variantId) {
                static::assertEquals($container->get(Connection::class)->fetchOne('SELECT MIN(price) FROM s_articles_prices WHERE articledetailsID = ?', [$variantId]), $shown[$position]);
            }
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function replacedPrices(): array
    {
        return ['additional condition' => [true], 'own prices' => [false]];
    }

    public function testPriceWithoutTaxIsLowestOfEntry(): void
    {
        $this->setConfig('hideNoInStock', true);
        $container = $this->getContainer();
        $products = $this->searchColors($this->createSearchWithLastVariantFirst(), true, [self::lastVariantFirst()], new PriceSorting());
        static::assertGreaterThan(3, \count($products));
        foreach ($products as $variantId => $product) {
            static::assertEquals($container->get(Connection::class)->fetchOne(
                'SELECT MIN(price.price)
                   FROM s_articles_details shown
                   INNER JOIN s_article_configurator_option_relations shownColor ON shownColor.article_id = shown.id AND shownColor.option_id IN (' . implode(', ', $this->getColors()) . ")
                   INNER JOIN s_article_configurator_option_relations color ON color.option_id = shownColor.option_id
                   INNER JOIN s_articles_details variant ON variant.id = color.article_id AND variant.articleID = shown.articleID AND variant.active = 1
                   INNER JOIN s_articles_prices price ON price.articledetailsID = variant.id AND price.pricegroup = 'EK' AND price.`from` = 1
                  WHERE shown.id = ? AND " . self::AVAILABLE,
                [$variantId]
            ), $product->getAttribute('search')?->get('price'));
        }
    }

    /**
     * @param list<ConditionInterface> $conditions
     *
     * @return array<int, BaseProduct> by id of the shown variant
     */
    private function searchColors(ProductNumberSearch $search, bool $expand, array $conditions, SortingInterface $sorting): array
    {
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK');
        $criteria = new Criteria();
        foreach ([new CategoryCondition([$context->getShop()->getCategory()->getId()]), new VariantCondition($this->getColors(), $expand, self::COLOR), ...$conditions] as $condition) {
            $criteria->addCondition($condition);
        }
        $result = [];
        foreach ($search->search($criteria->addSorting($sorting)->offset(0)->limit(1000), $context)->getProducts() as $product) {
            $result[$product->getVariantId()] = $product;
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    private function getFirstVariants(bool $expand, string $where, string $having = '1 = 1'): array
    {
        $ids = array_map(intval(...), $this->getContainer()->get(Connection::class)->fetchFirstColumn(
            'SELECT MIN(variant.id)
               FROM s_articles product
               INNER JOIN s_articles_details variant ON variant.articleID = product.id AND variant.active = 1
               INNER JOIN s_articles_attributes attribute ON attribute.articledetailsID = variant.id
               INNER JOIN s_article_configurator_option_relations color ON color.article_id = variant.id AND color.option_id IN (' . implode(', ', $this->getColors()) . ')
               INNER JOIN s_article_configurator_option_relations size ON size.article_id = variant.id
               INNER JOIN s_article_configurator_options sizeOption ON sizeOption.id = size.option_id AND sizeOption.group_id = ' . self::SIZE . '
              WHERE product.active = 1 AND ' . $where . '
                AND product.id IN (SELECT articleID FROM s_articles_categories_ro WHERE categoryID = 3)
              GROUP BY product.id' . ($expand ? ', color.option_id' : '') . '
             HAVING ' . $having
        ));
        static::assertGreaterThan(3, \count($ids));

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function getColors(): array
    {
        return array_map(intval(...), $this->getContainer()->get(Connection::class)->fetchFirstColumn('SELECT id FROM s_article_configurator_options WHERE group_id = ? ORDER BY id', [self::COLOR]));
    }

    /**
     * What the list is sorted by has to be that of the shown variant.
     *
     * @param list<int> $variantIds
     */
    private function assertOrder(?SortingInterface $sorting, array $variantIds): void
    {
        $column = match (true) {
            $sorting instanceof ProductStockSorting => 'variant.instock DESC',
            $sorting instanceof ProductNumberSorting => 'variant.ordernumber DESC',
            $sorting instanceof ProductAttributeSorting => 'attribute.attr2 DESC',
            $sorting instanceof DeliveryTimeSorting => DeliveryTimeKey::forSorting(false, new DateTimeImmutable()),
            default => null,
        };
        if ($column === null) {
            return;
        }
        static::assertSame($this->sortVariants($variantIds, $column), $variantIds);
    }

    /**
     * @param list<int> $variantIds
     *
     * @return list<int>
     */
    private function sortVariants(array $variantIds, string $order): array
    {
        return array_map(intval(...), $this->getContainer()->get(Connection::class)->fetchFirstColumn(
            'SELECT variant.id
               FROM s_articles product
               INNER JOIN s_articles_details variant ON variant.articleID = product.id
               INNER JOIN s_articles_attributes attribute ON attribute.articledetailsID = variant.id
              WHERE variant.id IN (' . implode(', ', $variantIds) . ')
              ORDER BY ' . $order . ', variant.id'
        ));
    }

    /**
     * @param list<ConditionHandlerInterface> $conditionHandlers asked before the ones of the shop
     * @param list<SortingHandlerInterface>   $sortingHandlers
     */
    private function createSearchWithLastVariantFirst(array $conditionHandlers = [], array $sortingHandlers = []): ProductNumberSearch
    {
        $container = $this->getContainer();
        $container->get(QueryBuilderFactory::class);
        $handlers = [];
        foreach (['condition', 'sorting'] as $type) {
            $handlers[$type] = iterator_to_array($container->getValue('shopware_searchdbal.' . $type . '_handlers'));
        }
        $variantIds = array_map(intval(...), $container->get(Connection::class)->fetchFirstColumn(
            'SELECT color.article_id
               FROM s_article_configurator_option_relations color
               INNER JOIN s_article_configurator_options colorOption ON colorOption.id = color.option_id AND colorOption.group_id = ?
               INNER JOIN s_article_configurator_option_relations size ON size.article_id = color.article_id
               INNER JOIN s_article_configurator_options sizeOption ON sizeOption.id = size.option_id AND sizeOption.group_id = ?
              ORDER BY color.article_id DESC',
            [self::COLOR, self::SIZE]
        ));
        $handlers['condition'][] = new class($variantIds) implements ConditionHandlerInterface {
            /**
             * @param list<int> $variantIds
             */
            public function __construct(private readonly array $variantIds)
            {
            }

            public function supportsCondition(ConditionInterface $condition)
            {
                return $condition->getName() === 'last_variant_first';
            }

            /**
             * The variants as the smallest table of the query, the last one first. The database starts with it and finds
             * the last variant of every entry first, as it can happen with the tables of a shop.
             */
            public function generateCondition(ConditionInterface $condition, QueryBuilder $query, ShopContextInterface $context)
            {
                $query->innerJoin('variant', '(SELECT ' . implode(' AS id UNION ALL SELECT ', $this->variantIds) . ' AS id)', 'lastVariantFirst', 'lastVariantFirst.id = variant.id');
            }
        };
        $factory = new QueryBuilderFactory(
            $container->get(Connection::class),
            $container->get('events'),
            new ArrayObject([...$conditionHandlers, ...$handlers['condition']]),
            new ArrayObject([...$sortingHandlers, ...$handlers['sorting']]),
            new SymfonyContainer()
        );

        return new ProductNumberSearch($factory, $container->get('events'), new ArrayObject(), static::createStub(Container::class));
    }

    private static function sortingOfPlugin(): SortingInterface
    {
        return new class() implements SortingInterface {
            public function getName()
            {
                return 'stock_of_plugin';
            }
        };
    }

    private static function lastVariantFirst(): ConditionInterface
    {
        return new class() implements ConditionInterface {
            public function getName()
            {
                return 'last_variant_first';
            }
        };
    }
}
