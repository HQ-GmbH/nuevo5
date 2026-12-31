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

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\SearchBundle\Condition\HasPseudoPriceCondition;
use Shopware\Bundle\SearchBundle\Condition\PriceCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Facet\PriceFacet;
use Shopware\Bundle\SearchBundle\Facet\VariantFacet;
use Shopware\Bundle\SearchBundle\FacetResult\RangeFacetResult;
use Shopware\Bundle\SearchBundle\ProductSearchInterface;
use Shopware\Bundle\SearchBundle\ProductSearchResult;
use Shopware\Bundle\SearchBundle\Sorting\PriceSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ProductServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\Product\Price;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;

/**
 * Lists with one entry per colour: the filters for prices have to go by the prices the entries show.
 */
class ExpandedVariantPricesTest extends TestCase
{
    private const COLOR = 6;
    private const SIZE = 7;

    /**
     * @var VariantFacet|false|null
     */
    private $originalFacet;

    /**
     * @var array<string, mixed>
     */
    private array $originalConfigs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalFacet = $this->setVariantFacet(new VariantFacet([self::COLOR, self::SIZE], [self::COLOR]));
        foreach (array_keys(self::settings()['sold out hidden'][1]) as $name) {
            $this->originalConfigs[$name] = $this->getContainer()->get('config')->get($name);
        }
        $connection = $this->getContainer()->get(Connection::class);
        // Several variants with the same price, half of them with a pseudo price; some sold out
        $connection->executeStatement('UPDATE s_articles_prices SET price = 10 + MOD(articledetailsID * 7, 5), pseudoprice = IF(MOD(articledetailsID, 2) = 0, 30, 0)');
        $connection->executeStatement('UPDATE s_articles_details SET laststock = 1, instock = 0 WHERE MOD(id, 7) IN (1, 2)');
        $connection->executeStatement('UPDATE s_articles_details SET minpurchase = 1 + MOD(id, 3) WHERE MOD(id, 7) > 2');
        // One colour of every fifth product completely
        $connection->executeStatement(
            'UPDATE s_articles_details SET laststock = 1, instock = 0 WHERE MOD(articleID, 5) = 0 AND id IN (
                SELECT relation.article_id FROM s_article_configurator_option_relations relation
                  INNER JOIN s_article_configurator_options o ON o.id = relation.option_id AND o.group_id = ? AND MOD(o.id, 2) = 0)',
            [self::COLOR]
        );
        $connection->executeStatement(
            "INSERT INTO s_articles_prices (pricegroup, `from`, `to`, articleID, articledetailsID, price, pseudoprice, percent)
             SELECT 'H', `from`, `to`, articleID, articledetailsID, 8 + MOD(articledetailsID * 3, 4), IF(MOD(articledetailsID, 5) < 2, 25, IF(MOD(articledetailsID, 4) = 0, NULL, 0)), 0
               FROM s_articles_prices WHERE pricegroup = 'EK' AND MOD(articledetailsID, 3) = 0"
        );
    }

    protected function tearDown(): void
    {
        $this->setVariantFacet($this->originalFacet);
        foreach ($this->originalConfigs as $name => $value) {
            $this->setConfig($name, $value);
        }
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, array<string, bool>}>
     */
    public static function settings(): array
    {
        $configs = ['hideNoInStock' => true, 'useLastGraduationForCheapestPrice' => false, 'calculateCheapestPriceWithMinPurchase' => false];

        return [
            'sold out hidden' => ['EK', $configs],
            'sold out shown' => ['EK', ['hideNoInStock' => false] + $configs],
            'minimum purchase' => ['EK', ['calculateCheapestPriceWithMinPurchase' => true] + $configs],
            'last graduation, merchants' => ['H', ['useLastGraduationForCheapestPrice' => true] + $configs],
            'merchants, sold out shown' => ['H', ['hideNoInStock' => false] + $configs],
        ];
    }

    /**
     * @param array<string, bool> $configs
     */
    #[DataProvider('settings')]
    public function testPseudoPriceFilterFindsTheEntriesThatShowOne(string $customerGroup, array $configs): void
    {
        $context = $this->prepare($customerGroup, $configs);

        $entries = $this->find($context, [new PriceCondition(0.01)])->getProducts();
        $shown = array_filter($entries, fn (ListProduct $product): bool => $this->listingPrice($product)->getCalculatedPseudoPrice() > 0);
        static::assertGreaterThan(5, \count($shown));
        static::assertGreaterThan(\count($shown), \count($entries), 'some entries have no pseudo price');

        $found = $this->find($context, [new HasPseudoPriceCondition()])->getProducts();
        static::assertSame($this->numbers($shown), $this->numbers($found));
    }

    public function testPriceFilterWithTheValuesOfTheResult(): void
    {
        $context = $this->prepare('EK', self::settings()['sold out hidden'][1]);

        foreach ([[new PriceCondition(12.0, 16.0)], [new HasPseudoPriceCondition()], [new PriceCondition(12.0, 16.0), new HasPseudoPriceCondition()]] as $conditions) {
            $result = $this->find($context, $conditions, true);
            $prices = array_map(fn (ListProduct $product): float => $this->listingPrice($product)->getCalculatedPrice(), $result->getProducts());
            static::assertNotEmpty($prices);
            $facet = $result->getFacets()[0] ?? null;
            static::assertInstanceOf(RangeFacetResult::class, $facet);
            static::assertEqualsWithDelta([min($prices), max($prices)], [$facet->getMin(), $facet->getMax()], 0.01);
        }
    }

    public function testEmptyPseudoPriceOfTheCustomerGroupIsNone(): void
    {
        $this->getContainer()->get(Connection::class)->executeStatement(
            "UPDATE s_articles_prices SET pseudoprice = IF(pricegroup = 'H', NULL, IF(MOD(articledetailsID, 3) = 0, 30, 0))"
        );
        $configs = self::settings()['sold out hidden'][1];

        foreach ([true, false] as $expand) {
            static::assertNotEmpty($this->find($this->prepare('EK', $configs), [new HasPseudoPriceCondition()], false, $expand)->getProducts());
            static::assertSame([], $this->numbers($this->find($this->prepare('H', $configs), [new HasPseudoPriceCondition()], false, $expand)->getProducts()));
        }
    }

    /**
     * @return array<string, array{string, bool, bool, bool}>
     */
    public static function priceGroupSettings(): array
    {
        return [
            'single variants' => ['EK', true, false, false],
            'single variants, sold out shown' => ['EK', true, false, true],
            'single variants, last graduation' => ['EK', true, true, false],
            'single variants, last graduation, sold out shown' => ['EK', true, true, true],
            'single variants, last graduation, sold out shown, merchants' => ['H', true, true, true],
            'products, last graduation' => ['EK', false, true, false],
            'products, last graduation, merchants' => ['H', false, true, false],
        ];
    }

    /**
     * The list shows, sorts and filters by a price of the product page: the one of a single piece, with "last
     * graduation" the last one if something is available.
     */
    #[DataProvider('priceGroupSettings')]
    public function testPriceGroupWithPricesOfTheProductPage(string $customerGroup, bool $expand, bool $lastGraduation, bool $showSoldOut): void
    {
        $container = $this->getContainer();
        $connection = $container->get(Connection::class);
        $groups = $connection->fetchAllKeyValue("SELECT groupkey, id FROM s_core_customergroups WHERE groupkey IN ('EK', 'H')");
        $connection->executeStatement('DELETE FROM s_core_pricegroups_discounts');
        // From one piece on, from a higher quantity on, only for merchants, different start for customers and merchants, only for customers
        foreach ([[1, 'EK', 1, 5], [1, 'EK', 10, 20], [1, 'H', 1, 10], [1, 'H', 5, 30], [2, 'EK', 5, 30], [2, 'H', 3, 25], [3, 'H', 4, 12], [4, 'EK', 5, 30], [4, 'H', 1, 10], [5, 'EK', 1, 8]] as [$id, $key, $quantity, $discount]) {
            $connection->executeStatement('INSERT IGNORE INTO s_core_pricegroups (id, description) VALUES (?, ?)', [$id, 'n5 ' . $id]);
            $connection->insert('s_core_pricegroups_discounts', ['groupID' => $id, 'customergroupID' => (int) $groups[$key], 'discountstart' => $quantity, 'discount' => $discount]);
        }
        $connection->executeStatement('UPDATE s_articles SET pricegroupID = 1 + MOD(id, 5), pricegroupActive = IF(MOD(id, 4) > 0, 1, 0)');
        // One price for all variants of a product, with graduated prices of its own; every second one also for merchants
        $connection->executeStatement('DELETE FROM s_articles_prices');
        foreach (["'EK', 1, '3'" => [20, 0], "'EK', 4, 'beliebig'" => [15, 0], "'H', 1, '3'" => [18, 1], "'H', 4, 'beliebig'" => [12, 1]] as $columns => [$price, $modulo]) {
            $connection->executeStatement('INSERT INTO s_articles_prices (pricegroup, `from`, `to`, articleID, articledetailsID, price, pseudoprice, percent)
                SELECT ' . $columns . ', articleID, id, ' . $price . ' + MOD(articleID * 7, 50) / 10, 0, 0 FROM s_articles_details WHERE ' . $modulo . ' = 0 OR MOD(articleID, 2) = 1');
        }

        $context = $this->prepare($customerGroup, [
            'hideNoInStock' => !$showSoldOut,
            'useLastGraduationForCheapestPrice' => $lastGraduation,
            'calculateCheapestPriceWithMinPurchase' => false,
        ]);
        $options = [];
        foreach ($connection->fetchAllNumeric('SELECT relation.article_id, o.id FROM s_article_configurator_option_relations relation INNER JOIN s_article_configurator_options o ON o.id = relation.option_id AND o.group_id = ?', [self::COLOR]) as [$variantId, $optionId]) {
            $options[(int) $variantId] = (int) $optionId;
        }
        $available = [];
        foreach ($connection->fetchAllKeyValue('SELECT id, articleID FROM s_articles_details WHERE active = 1 AND laststock * instock >= laststock * minpurchase') as $variantId => $productId) {
            $available[$productId . ($expand ? '/' . ($options[$variantId] ?? '') : '')] = true;
        }

        $result = $this->find($context, [], true, $expand, new PriceSorting());
        $shown = [];
        $expected = [];
        $soldOut = 0;
        foreach ($result->getProducts() as $number => $product) {
            $page = $container->get(ProductServiceInterface::class)->get((string) $number, $context);
            static::assertNotNull($page);
            $prices = $page->getPrices();
            $isAvailable = isset($available[$product->getId() . ($expand ? '/' . $options[$product->getVariantId()] : '')]);
            $soldOut += $isAvailable ? 0 : 1;
            $expected[$number] = round($prices[$lastGraduation && $isAvailable ? array_key_last($prices) : 0]->getCalculatedPrice(), 2);
            $shown[$number] = round($this->listingPrice($product)->getCalculatedPrice(), 2);
        }
        static::assertGreaterThan(20, \count($shown));
        static::assertSame($showSoldOut, $soldOut > 5);
        // The page rounds like the basket, the list once like the filter: one cent at most
        static::assertSame(array_keys($expected), array_keys($shown));
        static::assertEqualsWithDelta($expected, $shown, 0.011);

        $sorted = array_values($shown);
        sort($sorted);
        static::assertEqualsWithDelta($sorted, array_values($shown), 0.011, 'Order');
        $facet = $result->getFacets()[0] ?? null;
        static::assertInstanceOf(RangeFacetResult::class, $facet);
        static::assertEqualsWithDelta([min($shown), max($shown)], [$facet->getMin(), $facet->getMax()], 0.011);
        $limit = $sorted[intdiv(\count($sorted), 2)] + 0.011;
        $found = $this->find($context, [new PriceCondition(0.0, $limit)], false, $expand)->getProducts();
        static::assertCount(\count(array_filter($shown, static fn (float $price): bool => $price <= $limit)), $found);
    }

    /**
     * @param array<string, bool> $configs
     */
    private function prepare(string $customerGroup, array $configs): ShopContextInterface
    {
        foreach ($configs as $name => $value) {
            $this->setConfig($name, $value);
        }
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, 1, $customerGroup);
        $this->helper->refreshSearchIndexes($context->getShop());

        return $context;
    }

    /**
     * @param list<ConditionInterface> $conditions
     */
    private function find(ShopContextInterface $context, array $conditions, bool $priceFilter = false, bool $expand = true, ?SortingInterface $sorting = null): ProductSearchResult
    {
        $container = $this->getContainer();
        $optionIds = array_map(intval(...), $container->get(Connection::class)->fetchFirstColumn('SELECT id FROM s_article_configurator_options WHERE group_id = ? ORDER BY id', [self::COLOR]));
        $criteria = $container->get(StoreFrontCriteriaFactoryInterface::class)->createBaseCriteria([$context->getShop()->getCategory()->getId()], $context);
        static::assertInstanceOf(Criteria::class, $criteria);
        foreach ([...($expand ? [new VariantCondition($optionIds, true, self::COLOR)] : []), ...$conditions] as $condition) {
            $criteria->addCondition($condition);
        }
        if ($sorting !== null) {
            $criteria->addSorting($sorting);
        }
        if ($priceFilter) {
            $criteria->addFacet(new PriceFacet());
            $criteria->setGeneratePartialFacets(true);
        }

        return $container->get(ProductSearchInterface::class)->search($criteria->offset(0)->limit(1000), $context);
    }

    private function listingPrice(ListProduct $product): Price
    {
        $price = $product->getListingPrice();
        static::assertInstanceOf(Price::class, $price);

        return $price;
    }

    /**
     * @param array<ListProduct> $products
     *
     * @return list<string>
     */
    private function numbers(array $products): array
    {
        $numbers = array_values(array_map(static fn (ListProduct $product): string => $product->getNumber(), $products));
        sort($numbers);

        return $numbers;
    }
}
