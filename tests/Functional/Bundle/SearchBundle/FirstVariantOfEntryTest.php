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
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\SearchBundle\Condition\HasPseudoPriceCondition;
use Shopware\Bundle\SearchBundle\Condition\PriceCondition;
use Shopware\Bundle\SearchBundle\Condition\ProductAttributeCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\Sorting\PriceSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNumberSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductStockSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface;
use Shopware\Bundle\SearchBundleDBAL\ConditionHandlerInterface;
use Shopware\Bundle\SearchBundleDBAL\ProductNumberSearch;
use Shopware\Bundle\SearchBundleDBAL\QueryBuilder;
use Shopware\Bundle\SearchBundleDBAL\QueryBuilderFactory;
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
        $connection->executeStatement('UPDATE s_articles_details SET instock = MOD(id * 13, 50), laststock = IF(MOD(id, 7) < 3, 1, 0), minpurchase = 1');
        $connection->executeStatement('UPDATE s_articles_details SET instock = 0 WHERE MOD(id, 7) < 2');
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
        $filters = [];
        foreach ([[false, false], [false, true], [true, false], [true, true]] as [$expand, $hide]) {
            $name = ($expand ? 'colour expanded' : 'products') . ($hide ? ', sold out hidden' : '');
            $filters[$name . ', options'] = [$expand, $hide, [], '1 = 1'];
            $filters[$name . ', options, attribute'] = [$expand, $hide, [$attribute], "attribute.attr1 = 'n5-a'"];
            $filters[$name . ', options, attribute, price'] = [$expand, $hide, [$attribute, $price, new HasPseudoPriceCondition()], "attribute.attr1 = 'n5-a'"];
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

        foreach ([null, new PriceSorting(), new ProductStockSorting(SortingInterface::SORT_DESC), new ProductNumberSorting(SortingInterface::SORT_DESC)] as $sorting) {
            $criteria = $container->get(StoreFrontCriteriaFactoryInterface::class)->createBaseCriteria([$categoryId], $context);
            foreach ([new VariantCondition($colors, $expand, self::COLOR), new VariantCondition($sizes, false, self::SIZE), $this->lastVariantFirst(), ...$conditions] as $condition) {
                $criteria->addCondition($condition);
            }
            if ($sorting !== null) {
                $criteria->addSorting($sorting);
            }
            $result = $search->search($criteria->offset(0)->limit(1000), $context);
            $found = array_values(array_map(static fn (BaseProduct $product): int => $product->getVariantId(), $result->getProducts()));

            // Products without single variants are hidden if all variants are sold out; only the prices of the list leave
            // out every sold out variant
            $onlyAvailable = $hideSoldOut && ($expand || $sorting instanceof PriceSorting || \count($conditions) > 1);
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
            $this->assertOrder($connection, $sorting, $found);
        }
    }

    /**
     * Stock and number have to be the ones of the shown variant.
     *
     * @param list<int> $variantIds
     */
    private function assertOrder(Connection $connection, ?SortingInterface $sorting, array $variantIds): void
    {
        $column = match (true) {
            $sorting instanceof ProductStockSorting => 'instock',
            $sorting instanceof ProductNumberSorting => 'ordernumber',
            default => null,
        };
        if ($column === null) {
            return;
        }
        $sorted = $connection->fetchFirstColumn('SELECT id FROM s_articles_details WHERE id IN (' . implode(', ', $variantIds) . ') ORDER BY ' . $column . ' DESC, id');
        static::assertSame(array_map(intval(...), $sorted), $variantIds);
    }

    private function createSearchWithLastVariantFirst(): ProductNumberSearch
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
            new ArrayObject($handlers['condition']),
            new ArrayObject($handlers['sorting']),
            new SymfonyContainer()
        );

        return new ProductNumberSearch($factory, $container->get('events'), new ArrayObject(), static::createStub(Container::class));
    }

    private function lastVariantFirst(): ConditionInterface
    {
        return new class() implements ConditionInterface {
            public function getName()
            {
                return 'last_variant_first';
            }
        };
    }
}
