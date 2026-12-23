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

namespace Shopware\Tests\Functional\Bundle\SearchBundle;

use ArrayObject;
use Closure;
use Doctrine\DBAL\Connection;
use JsonSerializable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Shopware\Bundle\ESIndexingBundle\Product\ProductMapping;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\CloseoutCondition;
use Shopware\Bundle\SearchBundle\Condition\CombinedCondition;
use Shopware\Bundle\SearchBundle\Condition\CreateDateCondition;
use Shopware\Bundle\SearchBundle\Condition\HasPseudoPriceCondition;
use Shopware\Bundle\SearchBundle\Condition\ImmediateDeliveryCondition;
use Shopware\Bundle\SearchBundle\Condition\IsAvailableCondition;
use Shopware\Bundle\SearchBundle\Condition\ManufacturerCondition;
use Shopware\Bundle\SearchBundle\Condition\PriceCondition;
use Shopware\Bundle\SearchBundle\Condition\ProductAttributeCondition;
use Shopware\Bundle\SearchBundle\Condition\PropertyCondition;
use Shopware\Bundle\SearchBundle\Condition\ReleaseDateCondition;
use Shopware\Bundle\SearchBundle\Condition\SalesCondition;
use Shopware\Bundle\SearchBundle\Condition\ShippingFreeCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\Condition\VoteAverageCondition;
use Shopware\Bundle\SearchBundle\Condition\WeightCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Facet\HeightFacet;
use Shopware\Bundle\SearchBundle\Facet\ImmediateDeliveryFacet;
use Shopware\Bundle\SearchBundle\Facet\ManufacturerFacet;
use Shopware\Bundle\SearchBundle\Facet\PriceFacet;
use Shopware\Bundle\SearchBundle\Facet\ProductAttributeFacet;
use Shopware\Bundle\SearchBundle\Facet\PropertyFacet;
use Shopware\Bundle\SearchBundle\Facet\ShippingFreeFacet;
use Shopware\Bundle\SearchBundle\Facet\VariantFacet;
use Shopware\Bundle\SearchBundle\Facet\VoteAverageFacet;
use Shopware\Bundle\SearchBundle\Facet\WeightFacet;
use Shopware\Bundle\SearchBundle\FacetInterface;
use Shopware\Bundle\SearchBundle\ProductNumberSearchInterface;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ManualSorting;
use Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting;
use Shopware\Bundle\SearchBundle\Sorting\PopularitySorting;
use Shopware\Bundle\SearchBundle\Sorting\PriceSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductAttributeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNameSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNumberSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductStockSorting;
use Shopware\Bundle\SearchBundle\Sorting\ReleaseDateSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface;
use Shopware\Bundle\SearchBundleDBAL\ProductNumberSearch as DatabaseSearch;
use Shopware\Bundle\SearchBundleDBAL\QueryBuilderFactory;
use Shopware\Bundle\SearchBundleDBAL\VariantHelperInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\BaseProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Detail;
use Shopware\Models\Article\Price;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;

/**
 * Asks database and search server the same questions about the same products: total, order, shown variants and filter
 * values have to be equal. The products are the demo data, changed until they contain the difficult cases.
 *
 * N5_COMPARE_OUTPUT names a file for all differences, which the message of the test shortens.
 */
#[Group('elasticSearch')]
class SearchServerComparisonTest extends TestCase
{
    private const SIZE = 7;
    private const COLOR = 6;

    /**
     * @var VariantFacet|false|null
     */
    private $originalFacet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalFacet = $this->setVariantFacet(null);
        $this->changeDemoData($this->getContainer()->get(Connection::class));
    }

    protected function tearDown(): void
    {
        $this->setVariantFacet($this->originalFacet);
        parent::tearDown();
    }

    /**
     * @return array<string, array{list<int>, array<string, bool>, int, int, string}>
     */
    public static function settings(): array
    {
        $hide = ['hideNoInStock' => true, 'useLastGraduationForCheapestPrice' => false, 'calculateCheapestPriceWithMinPurchase' => false];
        $show = ['hideNoInStock' => false] + $hide;

        return [
            'colour expanded, sold out hidden' => [[self::COLOR], $hide, 1, 1, 'EK'],
            'colour expanded, sold out shown' => [[self::COLOR], $show, 1, 1, 'EK'],
            'colour and size expanded, last graduation, merchants' => [[self::COLOR, self::SIZE], ['useLastGraduationForCheapestPrice' => true] + $hide, 1, 1, 'H'],
            'size expanded, minimum purchase, US dollar' => [[self::SIZE], ['calculateCheapestPriceWithMinPurchase' => true] + $show, 1, 2, 'EK'],
            'nothing expanded, sold out hidden, language shop' => [[], $hide, 2, 1, 'EK'],
            'nothing expanded, sold out shown, merchants' => [[], $show, 1, 1, 'H'],
        ];
    }

    /**
     * @param list<int>           $expandGroupIds
     * @param array<string, bool> $configs
     */
    #[DataProvider('settings')]
    public function testSameResult(array $expandGroupIds, array $configs, int $shopId, int $currencyId, string $customerGroup): void
    {
        foreach ($configs as $name => $value) {
            $this->setConfig($name, $value);
        }
        $this->setVariantFacet(new VariantFacet([self::COLOR, self::SIZE, 14], $expandGroupIds));
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext($shopId, $currencyId, $customerGroup);
        $this->helper->refreshSearchIndexes($context->getShop());

        $database = $this->databaseSearch();
        $server = $this->getContainer()->get(ProductNumberSearchInterface::class);
        $differences = [];
        $compared = 0;
        foreach ($this->filters($expandGroupIds) as $filter => $conditions) {
            foreach ($this->sortings() as $sorting => $createSorting) {
                $create = fn (): Criteria => $this->criteria($context, $conditions, $createSorting === null ? [] : [$createSorting()]);
                $expected = $database->search($create(), $context);
                $actual = $server->search($create(), $context);
                ++$compared;
                if ($this->isAmbiguous($conditions)) {
                    $missing = array_diff($this->ids($expected), $this->ids($actual));
                    if ($missing !== []) {
                        $differences[] = $filter . ' | ' . $sorting . ': missing ' . implode(' ', $missing);
                    }
                    continue;
                }
                $this->compareProducts($filter . ' | ' . $sorting, $expected, $actual, $createSorting !== null, $differences);
            }
            foreach ([true, false] as $partial) {
                $create = fn (): Criteria => $this->criteria($context, $conditions, [], $this->facets($conditions, $partial), $partial);
                ++$compared;
                if ($partial && $this->isAmbiguous($conditions)) {
                    continue;
                }
                $this->compareFacets($filter . ' | ' . ($partial ? 'filter values for the result' : 'all filter values'), $database->search($create(), $context), $server->search($create(), $context), $differences);
            }
            $this->comparePages($filter, $context, $conditions, $server, $differences);
        }

        $output = getenv('N5_COMPARE_OUTPUT');
        if ($output) {
            file_put_contents($output, sprintf("== %s: %d of %d\n%s\n", json_encode([$expandGroupIds, $configs, $shopId, $currencyId, $customerGroup], JSON_THROW_ON_ERROR), \count($differences), $compared, implode("\n", $differences)), FILE_APPEND);
        }
        static::assertGreaterThan(400, $compared);
        static::assertSame([], \array_slice($differences, 0, 20), \count($differences) . ' differences');
    }

    /**
     * Price, stock and deletion of one variant change the entries of its product, also those other variants stand for.
     */
    public function testChangeOfOneVariant(): void
    {
        $this->setConfig('hideNoInStock', true);
        $this->setVariantFacet(new VariantFacet([self::COLOR, self::SIZE], [self::COLOR]));
        $container = $this->getContainer();
        $context = $container->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK');
        $this->helper->refreshSearchIndexes($context->getShop());
        $models = $container->get(ModelManager::class);
        $connection = $container->get(Connection::class);

        // First variants of the products with the most variants in one colour
        $variantIds = array_map(intval(...), $connection->fetchFirstColumn(
            'SELECT MIN(variant.id) FROM s_articles_details variant
               INNER JOIN s_article_configurator_option_relations relation ON relation.article_id = variant.id
               INNER JOIN s_article_configurator_options o ON o.id = relation.option_id AND o.group_id = ?
               INNER JOIN s_articles_attributes attribute ON attribute.articledetailsID = variant.id
              WHERE variant.active = 1 AND variant.laststock * variant.instock >= variant.laststock * variant.minpurchase
              GROUP BY variant.articleID, o.id HAVING COUNT(*) > 1 AND SUM(variant.kind = 1) = 0 ORDER BY COUNT(*) DESC, variant.articleID LIMIT 3',
            [self::COLOR]
        ));
        static::assertCount(3, $variantIds);

        $before = $this->compareAll($context);
        $price = $models->find(Detail::class, $variantIds[0])?->getPrices()->first();
        static::assertInstanceOf(Price::class, $price);
        $price->setPrice(0.42);
        $models->flush();
        $afterPrice = $this->synchronizeAndCompare($context);
        static::assertNotSame($before, $afterPrice);

        // As sOrder does it
        $number = (string) $connection->fetchOne('SELECT ordernumber FROM s_articles_details WHERE id = ?', [$variantIds[1]]);
        $connection->executeStatement('UPDATE s_articles_details SET instock = 0, laststock = 1 WHERE id = ?', [$variantIds[1]]);
        $container->get('events')->notify('product_stock_was_changed', ['number' => $number, 'quantity' => 1]);
        $afterOrder = $this->synchronizeAndCompare($context);
        static::assertNotSame($afterPrice, $afterOrder);

        $variant = $models->find(Detail::class, $variantIds[2]);
        static::assertInstanceOf(Detail::class, $variant);
        $models->remove($variant);
        $models->flush();
        static::assertNotSame($afterOrder, $this->synchronizeAndCompare($context));
    }

    /**
     * Filter by pseudo price with expanded variants: the database takes the pseudo price from any variant of an entry
     * (a column outside of GROUP BY). The search server finds all entries with such a variant, never fewer.
     *
     * @param list<ConditionInterface> $conditions
     */
    private function isAmbiguous(array $conditions): bool
    {
        $expanded = array_filter($conditions, static fn (ConditionInterface $condition): bool => $condition instanceof VariantCondition && $condition->expandVariants());

        return $expanded !== [] && array_filter($conditions, static fn (ConditionInterface $condition): bool => $condition instanceof HasPseudoPriceCondition) !== [];
    }

    /**
     * @return array<string, list<string>> hits by filter
     */
    private function synchronizeAndCompare(ShopContextInterface $context): array
    {
        $container = $this->getContainer();
        $container->get('shopware_elastic_search.orm_backlog_subscriber')->processQueue();
        $reader = $container->get('shopware_elastic_search.backlog_reader');
        $backlogs = $reader->read($reader->getLastBacklogId(), 500);
        static::assertNotSame([], $backlogs);
        $index = $container->get('shopware_elastic_search.index_factory')->createShopIndex($context->getShop(), ProductMapping::TYPE);
        $container->get('shopware_elastic_search.backlog_processor')->process($index, $backlogs);
        $reader->setLastBacklogId($backlogs[array_key_last($backlogs)]->getId());
        $container->get('shopware_elastic_search.client')->indices()->refresh(['index' => $index->getName()]);

        return $this->compareAll($context);
    }

    /**
     * @return array<string, list<string>> hits by filter
     */
    private function compareAll(ShopContextInterface $context): array
    {
        $database = $this->databaseSearch();
        $server = $this->getContainer()->get(ProductNumberSearchInterface::class);
        $hits = [];
        $differences = [];
        foreach (\array_slice($this->filters([self::COLOR]), 12, 8) as $filter => $conditions) {
            $create = fn (): Criteria => $this->criteria($context, $conditions, [new PriceSorting(SortingInterface::SORT_ASC)]);
            $expected = $database->search($create(), $context);
            $this->compareProducts($filter, $expected, $server->search($create(), $context), true, $differences);
            $hits[$filter] = $this->ids($expected);
        }
        static::assertSame([], $differences);

        return $hits;
    }

    /**
     * @param list<string> $differences
     */
    private function compareProducts(string $name, ProductNumberSearchResult $expected, ProductNumberSearchResult $actual, bool $sorted, array &$differences): void
    {
        $expectedIds = $this->ids($expected);
        $actualIds = $this->ids($actual);
        if ($expected->getTotalCount() !== $actual->getTotalCount()) {
            $differences[] = \sprintf('%s: total %d, search server %d', $name, $expected->getTotalCount(), $actual->getTotalCount());
        }
        $missing = array_diff($expectedIds, $actualIds);
        $extra = array_diff($actualIds, $expectedIds);
        if ($missing !== [] || $extra !== []) {
            $differences[] = \sprintf('%s: missing %s, not expected %s', $name, implode(' ', \array_slice($missing, 0, 8)), implode(' ', \array_slice($extra, 0, 8)));
        } elseif ($sorted && $expectedIds !== $actualIds) {
            $position = (int) array_key_first(array_diff_assoc($expectedIds, $actualIds));
            $differences[] = \sprintf('%s: order from position %d: %s, search server %s', $name, $position, implode(' ', \array_slice($expectedIds, $position, 5)), implode(' ', \array_slice($actualIds, $position, 5)));
        }
    }

    /**
     * @param list<string> $differences
     */
    private function compareFacets(string $name, ProductNumberSearchResult $expected, ProductNumberSearchResult $actual, array &$differences): void
    {
        $values = [];
        foreach ([$expected, $actual] as $side => $result) {
            foreach ($result->getFacets() as $facet) {
                if ($facet->getFacetName() === 'bla') {
                    // Of a plugin in the tests, only for the search server
                    continue;
                }
                $value = $this->normalize($facet);
                if ($facet->getFacetName() === 'vote_average') {
                    // The number of products, which the shop does not show: the joins of the database query multiply it
                    static::assertIsArray($value);
                    $value['values'] = array_map(static fn (array $item): mixed => $item['id'], $value['values']);
                }
                $values[$facet->getFacetName()][$side] = json_encode($value, JSON_THROW_ON_ERROR);
            }
        }
        foreach ($values as $facet => $sides) {
            $expectedValues = $sides[0] ?? 'none';
            $actualValues = $sides[1] ?? 'none';
            if ($expectedValues !== $actualValues) {
                $position = max(0, strspn($expectedValues ^ $actualValues, "\0") - 60);
                $differences[] = \sprintf('%s: %s: %s, search server %s', $name, $facet, substr($expectedValues, $position, 160), substr($actualValues, $position, 160));
            }
        }
    }

    /**
     * Every entry exactly once, however small the pages are.
     *
     * @param list<ConditionInterface> $conditions
     * @param list<string>             $differences
     */
    private function comparePages(string $filter, ShopContextInterface $context, array $conditions, ProductNumberSearchInterface $server, array &$differences): void
    {
        $sorting = static fn (): array => [new PriceSorting(SortingInterface::SORT_DESC)];
        $all = $this->ids($server->search($this->criteria($context, $conditions, $sorting()), $context));
        $pages = [];
        for ($offset = 0; $offset < 60; $offset += 7) {
            $criteria = $this->criteria($context, $conditions, $sorting())->offset($offset)->limit(7);
            array_push($pages, ...$this->ids($server->search($criteria, $context)));
        }
        if ($pages !== \array_slice($all, 0, 63)) {
            $differences[] = $filter . ' | pages: not the same products as in one page';
        }
        $products = array_map(static fn (string $id): string => explode('/', $id)[0], $all);
        $expanded = array_filter($conditions, static fn (ConditionInterface $condition): bool => $condition instanceof VariantCondition && $condition->expandVariants());
        if ($expanded === [] && $products !== array_unique($products)) {
            $differences[] = $filter . ' | pages: a product is listed twice';
        }
    }

    /**
     * @param list<int> $expandGroupIds
     *
     * @return array<string, list<ConditionInterface>>
     */
    private function filters(array $expandGroupIds): array
    {
        $connection = $this->getContainer()->get(Connection::class);
        $options = static fn (int $group): array => array_map(intval(...), $connection->fetchFirstColumn(
            'SELECT o.id FROM s_article_configurator_options o INNER JOIN s_article_configurator_option_relations r ON r.option_id = o.id WHERE o.group_id = ? GROUP BY o.id ORDER BY COUNT(*) DESC, o.id',
            [$group]
        ));
        $condition = static fn (int $group, int $offset = 0, ?int $length = null): VariantCondition => new VariantCondition(\array_slice($options($group), $offset, $length), \in_array($group, $expandGroupIds, true), $group);
        $manufacturers = array_map(intval(...), $connection->fetchFirstColumn('SELECT supplierID FROM s_articles GROUP BY supplierID ORDER BY COUNT(*) DESC, supplierID LIMIT 2'));
        $property = (int) $connection->fetchOne('SELECT valueID FROM s_filter_articles GROUP BY valueID ORDER BY COUNT(*) DESC, valueID LIMIT 1');

        $filters = [
            'no filter' => [],
            'manufacturer' => [new ManufacturerCondition($manufacturers)],
            'property' => [new PropertyCondition([$property])],
            'price' => [new PriceCondition(10.0, 50.0)],
            'immediate delivery' => [new ImmediateDeliveryCondition()],
            'available' => [new IsAvailableCondition()],
            'closeout' => [new CloseoutCondition()],
            'pseudo price' => [new HasPseudoPriceCondition()],
            'weight' => [new WeightCondition(1.0, 5.0)],
            'sales' => [new SalesCondition(1)],
            'attribute' => [new ProductAttributeCondition('attr1', '=', 'n5-a')],
            'release date' => [new ReleaseDateCondition(ReleaseDateCondition::DIRECTION_PAST, 20)],
            'attribute, not equal' => [new ProductAttributeCondition('attr1', '!=', 'n5-a')],
            'attribute, none of' => [new ProductAttributeCondition('attr1', 'NOT IN', ['n5-a', 'n5-x'])],
            'rating' => [new VoteAverageCondition(3)],
        ];
        $variants = [
            'one colour' => [$condition(self::COLOR, 0, 1)],
            'three colours' => [$condition(self::COLOR, 0, 3)],
            'all colours' => [$condition(self::COLOR)],
            'one size' => [$condition(self::SIZE, 1, 1)],
            'three sizes' => [$condition(self::SIZE, 0, 3)],
            'one colour, one size' => [$condition(self::COLOR, 0, 1), $condition(self::SIZE, 0, 1)],
            'colours and sizes' => [$condition(self::COLOR, 0, 4), $condition(self::SIZE, 1, 4)],
            'all colours, sizes from the end' => [$condition(self::COLOR), $condition(self::SIZE, 2)],
        ];
        foreach ($variants as $name => $conditions) {
            $filters[$name] = $conditions;
        }
        $others = [
            'price' => new PriceCondition(12.0, 60.0),
            'immediate delivery' => new ImmediateDeliveryCondition(),
            'available' => new IsAvailableCondition(),
            'pseudo price' => new HasPseudoPriceCondition(),
            'manufacturer' => new ManufacturerCondition($manufacturers),
            'weight' => new WeightCondition(1.0, 5.0),
            'closeout' => new CloseoutCondition(),
            'attribute' => new ProductAttributeCondition('attr1', '=', 'n5-a'),
            'release date' => new ReleaseDateCondition(ReleaseDateCondition::DIRECTION_PAST, 20),
            'stream' => new CombinedCondition([new ShippingFreeCondition(), new CreateDateCondition(50000)]),
        ];
        foreach ($others as $name => $other) {
            foreach (['three colours', 'three sizes', 'colours and sizes'] as $variant) {
                $filters[$variant . ', ' . $name] = [...$variants[$variant], $other];
            }
        }
        $filters['colours and sizes, price, immediate delivery'] = [...$variants['colours and sizes'], $others['price'], $others['immediate delivery']];

        return $filters;
    }

    /**
     * @return array<string, Closure(): SortingInterface|null>
     */
    private function sortings(): array
    {
        $sortings = ['no sorting' => null];
        foreach ([PriceSorting::class, ProductNameSorting::class, ProductNumberSorting::class, ProductStockSorting::class, PopularitySorting::class, ReleaseDateSorting::class, ManufacturerSorting::class, DeliveryTimeSorting::class, ManualSorting::class] as $class) {
            foreach ([SortingInterface::SORT_ASC, SortingInterface::SORT_DESC] as $direction) {
                $sortings[substr((string) strrchr($class, '\\'), 1) . ' ' . $direction] = static fn (): SortingInterface => new $class($direction);
            }
        }

        foreach ([SortingInterface::SORT_ASC, SortingInterface::SORT_DESC] as $direction) {
            $sortings['attribute ' . $direction] = static fn (): SortingInterface => new ProductAttributeSorting('attr3', $direction);
        }

        return $sortings;
    }

    /**
     * @param list<ConditionInterface> $conditions
     *
     * @return list<FacetInterface>
     */
    private function facets(array $conditions, bool $partial): array
    {
        $expanded = array_filter($conditions, static fn (ConditionInterface $condition): bool => $condition instanceof VariantCondition && $condition->expandVariants());
        $prices = array_filter($conditions, static fn (ConditionInterface $condition): bool => $condition instanceof PriceCondition || $condition instanceof HasPseudoPriceCondition);

        $someVariants = array_filter($conditions, static fn (ConditionInterface $condition): bool => $condition instanceof HasPseudoPriceCondition || $condition instanceof ImmediateDeliveryCondition) !== [];

        return [
            // The price facet of the database search joins the expanded groups twice in this case and fails (NonUniqueAlias)
            ...($partial && $expanded !== [] && $prices !== [] ? [] : [new PriceFacet()]),
            new ManufacturerFacet(),
            new PropertyFacet(),
            new ImmediateDeliveryFacet(),
            new ShippingFreeFacet(),
            new VoteAverageFacet(),
            // Here the database only looks at the sizes of the variants with a pseudo price or in stock, the search server at all
            ...($partial && $someVariants ? [] : [new WeightFacet('Weight', 'kg', 2), new HeightFacet('Height', 'cm', 0)]),
            new ProductAttributeFacet('attr1', ProductAttributeFacet::MODE_VALUE_LIST_RESULT, 'attr1', 'Attribute'),
            new ProductAttributeFacet('attr2', ProductAttributeFacet::MODE_BOOLEAN_RESULT, 'attr2', 'Yes or no'),
            $this->getContainer()->get(VariantHelperInterface::class)->getVariantFacet() ?? new VariantFacet(),
        ];
    }

    /**
     * @param list<ConditionInterface> $conditions
     * @param list<SortingInterface>   $sortings
     * @param list<FacetInterface>     $facets
     */
    private function criteria(ShopContextInterface $context, array $conditions, array $sortings, array $facets = [], bool $partialFacets = false): Criteria
    {
        $criteria = $this->getContainer()->get(StoreFrontCriteriaFactoryInterface::class)->createBaseCriteria([$context->getShop()->getCategory()->getId()], $context);
        static::assertTrue($criteria->hasBaseCondition((new CategoryCondition([1]))->getName()));
        foreach ($conditions as $condition) {
            $criteria->addCondition($condition);
        }
        foreach ($sortings as $sorting) {
            $criteria->addSorting($sorting);
        }
        foreach ($facets as $facet) {
            $criteria->addFacet($facet);
        }

        $criteria->setGeneratePartialFacets($partialFacets);

        return $criteria->offset(0)->limit(1000);
    }

    /**
     * @return list<string> product and variant
     */
    private function ids(ProductNumberSearchResult $result): array
    {
        return array_values(array_map(static fn (BaseProduct $product): string => $product->getId() . '/' . $product->getVariantId(), $result->getProducts()));
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof JsonSerializable) {
            $value = $value->jsonSerialize();
        }
        if (\is_array($value)) {
            unset($value['attributes'], $value['media'], $value['template']);

            return array_map($this->normalize(...), $value);
        }

        return \is_int($value) || \is_float($value) ? round((float) $value, 3) : $value;
    }

    /**
     * The search of the database, also with the search server switched on.
     */
    private function databaseSearch(): DatabaseSearch
    {
        $container = $this->getContainer();
        $container->get('shopware_search.product_number_search');
        $facetHandlers = $container->getValue('shopware_searchdbal.facet_handlers');
        static::assertIsArray($facetHandlers);

        return new DatabaseSearch(
            $container->get(QueryBuilderFactory::class),
            $container->get('events'),
            new ArrayObject($facetHandlers),
            $container
        );
    }

    private function changeDemoData(Connection $connection): void
    {
        $statements = [
            // Stock, closeouts, inactive variants
            'UPDATE s_articles_details SET instock = MOD(id * 13, 5) WHERE MOD(id, 3) = 0',
            'UPDATE s_articles_details SET instock = 0, laststock = 1 WHERE MOD(id, 7) IN (1, 2)',
            'UPDATE s_articles_details SET laststock = 1 WHERE MOD(id, 5) = 0',
            'UPDATE s_articles_details SET minpurchase = 1 + MOD(id, 3) WHERE MOD(id, 11) = 0',
            'UPDATE s_articles_details SET active = 0 WHERE MOD(id, 17) = 0 AND kind = 2',
            // Every variant has its own price, some with graduated and pseudo prices
            'UPDATE s_articles_prices SET price = ROUND(price * (1 + MOD(articledetailsID * 7, 13) / 10), 4) WHERE `from` = 1',
            'UPDATE s_articles_prices SET pseudoprice = price * 1.3 WHERE MOD(articledetailsID, 4) = 0',
            "UPDATE s_articles_prices SET `to` = '9' WHERE `to` = 'beliebig' AND `from` = 1 AND MOD(articledetailsID, 6) = 0",
            "INSERT INTO s_articles_prices (pricegroup, `from`, `to`, articleID, articledetailsID, price, pseudoprice, percent)
             SELECT pricegroup, 10, 'beliebig', articleID, articledetailsID, price * 0.7, 0, 0 FROM s_articles_prices WHERE `from` = 1 AND `to` = '9'",
            "INSERT INTO s_articles_prices (pricegroup, `from`, `to`, articleID, articledetailsID, price, pseudoprice, percent)
             SELECT 'H', `from`, `to`, articleID, articledetailsID, price * (0.6 + MOD(articledetailsID, 5) / 10), IF(MOD(articledetailsID, 9) = 0, price * 2, 0), 0
               FROM s_articles_prices WHERE pricegroup = 'EK' AND MOD(articledetailsID, 5) < 2",
            "UPDATE s_core_customergroups SET mode = 1, discount = 7.5 WHERE groupkey = 'H'",
            'UPDATE s_articles SET pricegroupID = 1, pricegroupActive = 1 WHERE MOD(id, 9) = 0',
            'INSERT INTO s_core_pricegroups_discounts (groupID, customergroupID, discount, discountstart) VALUES (1, 1, 5, 1), (1, 1, 20, 10), (1, 2, 10, 1), (1, 2, 30, 5)',
            // Names and numbers of all kinds
            'UPDATE s_articles SET name = LOWER(name) WHERE MOD(id, 4) = 0',
            "UPDATE s_articles SET name = CONCAT(ELT(1 + MOD(id, 9), 'Ärmel ', 'éclair ', 'Öl-', '(', '\"', '1.5 ', 'ß_', '&', 'Zz! '), name) WHERE MOD(id, 5) = 0",
            'UPDATE s_articles_details SET ordernumber = LOWER(ordernumber) WHERE MOD(id, 6) = 0',
            "UPDATE s_articles_details SET ordernumber = REPLACE(ordernumber, 'SW', ELT(1 + MOD(id, 4), 'SW_', 'SW-', 'AB.', 'sw')) WHERE MOD(id, 5) = 1",
            'UPDATE s_articles_supplier SET name = LOWER(name) WHERE MOD(id, 2) = 0',
            'UPDATE s_articles SET supplierID = (SELECT id FROM s_articles_supplier ORDER BY MD5(CONCAT(id, s_articles.id)) LIMIT 1) WHERE MOD(id, 3) = 0',
            // Dates, sizes, free text fields
            'UPDATE s_articles SET datum = DATE_SUB(:today, INTERVAL MOD(id, 6) DAY), changetime = DATE_SUB(:now, INTERVAL MOD(id * 37, 1000) MINUTE)',
            "UPDATE s_articles_details SET shippingtime = ELT(1 + MOD(id * 7, 9), '3', '1-2 Tage', '2 Wochen', '', '10', '1', 'KW 3', 'sofort', '5 - 7') WHERE MOD(id, 2) = 0",
            'UPDATE s_articles_details SET releasedate = DATE_ADD(:today, INTERVAL (CAST(MOD(id, 40) AS SIGNED) - 30) DAY) WHERE MOD(id, 4) = 0',
            'UPDATE s_articles_details SET weight = MOD(id * 3, 17) / 2, height = MOD(id, 9) WHERE MOD(id, 3) < 2',
            'UPDATE s_articles_details SET shippingfree = 1 WHERE articleID IN (SELECT id FROM s_articles WHERE MOD(id, 2) = 0)',
            "UPDATE s_articles_attributes SET attr1 = ELT(1 + MOD(articledetailsID, 3), 'n5-a', 'n5-b', NULL)",
            // Empty and "0" are no "yes"; several words, empty and missing values for the sorting
            "UPDATE s_articles_attributes SET attr2 = ELT(1 + MOD(articledetailsID, 4), '', '0', NULL, '1'), attr3 = ELT(1 + MOD(articledetailsID, 5), 'b a', 'a c', '', NULL, 'c')",
            // More than ten different averages
            "INSERT INTO s_articles_vote (articleID, name, headline, comment, points, datum, active, email, answer)
             SELECT product.id, 'n5', '', '', IF(numbers.n <= MOD(product.id, 7), 5, 1), '2026-01-01', 1, '', ''
               FROM s_articles product INNER JOIN (SELECT 1 AS n UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7) numbers ON numbers.n <= 1 + MOD(product.id, 6)
              WHERE MOD(product.id, 8) > 0",
            'INSERT INTO s_categories_manual_sorting (category_id, product_id, position) SELECT 3, id, MOD(id * 7, 40) FROM s_articles WHERE MOD(id, 3) = 1',
            'INSERT IGNORE INTO s_articles_top_seller_ro (article_id, sales) SELECT id, MOD(id, 4) FROM s_articles',
            // The main variant is sold out or inactive, others are not
            'UPDATE s_articles_details SET instock = 0, laststock = 1 WHERE kind = 1 AND MOD(articleID, 5) = 2',
        ];
        foreach ($statements as $statement) {
            // The time of PHP, which the searches use too: the database can be in another time zone
            $connection->executeStatement(strtr($statement, [':today' => "'" . date('Y-m-d') . "'", ':now' => "'" . date('Y-m-d H:i:s') . "'"]));
        }
    }
}
