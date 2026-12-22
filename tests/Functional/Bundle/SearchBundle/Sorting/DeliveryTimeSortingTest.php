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

namespace Shopware\Tests\Functional\Bundle\SearchBundle\Sorting;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Shopware\Bundle\ESIndexingBundle\Product\ProductProvider;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductNumberSearchInterface;
use Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNameSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\BaseProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContext;
use Shopware\Models\Article\Article;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\TestCase;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

#[Group('skipElasticsearch')]
class DeliveryTimeSortingTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    public function testFastestFirst(): void
    {
        $this->assertOrder(
            $this->products(),
            ['n5-stock', 'n5-esd', 'n5-two', 'n5-release', 'n5-five', 'n5-weeks', 'n5-text', 'n5-none', 'n5-sold-out'],
            new DeliveryTimeSorting()
        );
    }

    public function testLongestFirstKeepsUnknownLast(): void
    {
        $this->assertOrder(
            $this->products(),
            ['n5-weeks', 'n5-five', 'n5-release', 'n5-two', 'n5-stock', 'n5-esd', 'n5-text', 'n5-none', 'n5-sold-out'],
            new DeliveryTimeSorting(SortingInterface::SORT_DESC)
        );
    }

    public function testNextSortingDecidesWithinTheSameTime(): void
    {
        $this->assertOrder(
            ['n5-c' => ['shippingTime' => '2'], 'n5-a' => ['shippingTime' => '2-3'], 'n5-b' => ['shippingTime' => '1'], 'n5-d' => ['shippingTime' => '2 Tage']],
            ['n5-b', 'n5-d', 'n5-c', 'n5-a'],
            new DeliveryTimeSorting(),
            new ProductNameSorting(SortingInterface::SORT_DESC)
        );
    }

    public function testPagesHaveEveryProductOnce(): void
    {
        $context = $this->getContext();
        $category = $this->helper->createCategory(['parent' => 3]);
        $products = [];
        foreach (range(10, 20) as $number) {
            $products['n5-' . $number] = ['shippingTime' => $number < 15 ? '3' : 'auf Anfrage'];
        }
        $this->createProducts($products, $context, $category);
        foreach ([SortingInterface::SORT_ASC, SortingInterface::SORT_DESC] as $direction) {
            $numbers = [];
            foreach ([0, 4, 8] as $offset) {
                $criteria = new Criteria();
                $criteria->addBaseCondition(new CategoryCondition([$category->getId()]));
                $criteria->addSorting(new DeliveryTimeSorting($direction));
                $criteria->addSorting(new ManufacturerSorting($direction));
                $criteria->offset($offset)->limit(4);
                foreach ($this->getContainer()->get(ProductNumberSearchInterface::class)->search($criteria, $context)->getProducts() as $product) {
                    $numbers[] = $product->getNumber();
                }
            }
            static::assertSame(array_keys($products), $numbers);
        }
    }

    public function testEachVariantCountsForItself(): void
    {
        $context = $this->getContext();
        $category = $this->helper->createCategory(['parent' => 3]);
        $groups = $this->helper->insertConfiguratorData(['n5-size' => ['n5-s', 'n5-m', 'n5-l']]);
        $configurator = $this->helper->createConfiguratorSet($groups);
        $prices = ['prices' => $this->helper->getGraduatedPrices($context->getCurrentCustomerGroup()->getKey())];
        $variants = $this->helper->generateVariants($configurator['groups'], 'n5-variant-', $prices + $this->helper->getUnitData());
        static::assertCount(3, $variants);
        foreach (['5', '1 Woche', '2'] as $index => $text) {
            $variants[$index] = array_merge($variants[$index], ['inStock' => 0, 'lastStock' => false, 'releaseDate' => null, 'shippingTime' => $text]);
        }
        // The main variant has none of the options and only counts without expanded variants
        $product = array_merge($this->getProduct('n5-variant-', $context, $category, ['shippingTime' => '9']), ['configuratorSet' => $configurator, 'variants' => $variants]);
        $this->helper->createProduct($product);
        $this->createProduct('n5-other', $context, $category, ['shippingTime' => '3']);

        $options = array_map(static fn (array $option): int => (int) $option['id'], $configurator['groups'][0]['options']);
        $order = function (SortingInterface $sorting, ?VariantCondition $condition) use ($category, $context): array {
            $criteria = new Criteria();
            $criteria->addBaseCondition(new CategoryCondition([$category->getId()]));
            if ($condition) {
                $criteria->addCondition($condition);
            }
            $criteria->addSorting($sorting);
            $criteria->offset(0)->limit(10);

            return array_values(array_map(
                static fn (BaseProduct $product): string => $product->getNumber(),
                $this->getContainer()->get(ProductNumberSearchInterface::class)->search($criteria, $context)->getProducts()
            ));
        };
        static::assertSame(['n5-other', 'n5-variant-'], $order(new DeliveryTimeSorting(), null));
        $expanded = new VariantCondition($options, true, (int) $configurator['groups'][0]['id']);
        static::assertSame(['n5-variant-3', 'n5-variant-1', 'n5-variant-2'], $order(new DeliveryTimeSorting(), $expanded));
        static::assertSame(['n5-variant-2', 'n5-variant-1', 'n5-variant-3'], $order(new DeliveryTimeSorting(SortingInterface::SORT_DESC), $expanded));
    }

    public function testIndexHasTheSameValues(): void
    {
        $context = $this->getContext();
        $products = $this->createProducts($this->products(), $context, $this->helper->createCategory(['parent' => 3]));
        $indexed = $this->getContainer()->get(ProductProvider::class)->get($context->getShop(), array_keys($products));
        $releaseDay = intdiv((int) strtotime(self::inDays(4) . ' UTC'), 86400);
        static::assertSame(['sortKey' => 0, 'releaseDay' => $releaseDay], $indexed['n5-release']->getDeliveryTime());
        static::assertSame(['sortKey' => 14, 'releaseDay' => null], $indexed['n5-weeks']->getDeliveryTime());
        $document = json_decode(json_encode($indexed['n5-weeks'], JSON_THROW_ON_ERROR), true);
        static::assertSame(['sortKey' => 14, 'releaseDay' => null], $document['deliveryTime']);
        static::assertSame(mb_strtolower($document['manufacturer']['name']), $document['manufacturerSortName']);
        static::assertSame('n5-weeks', $document['numberSortName']);
    }

    /**
     * @param array<string, mixed> $additionally data of the main variant, "esd" for a download
     *
     * @return array<string, mixed>
     */
    protected function getProduct(string $number, ShopContext $context, ?Category $category = null, $additionally = []): array
    {
        $product = parent::getProduct($number, $context, $category);
        unset($additionally['esd']);
        $product['name'] = $number;
        $product['lastStock'] = false;
        $product['mainDetail'] = array_merge($product['mainDetail'], ['inStock' => 0, 'lastStock' => false, 'shippingTime' => null, 'releaseDate' => null], $additionally);

        return $product;
    }

    protected function createProduct(string $number, ShopContext $context, Category $category, $additionally): Article
    {
        $product = parent::createProduct($number, $context, $category, $additionally);
        if (isset($additionally['esd'])) {
            $variant = $product->getMainDetail();
            static::assertNotNull($variant);
            $this->getContainer()->get(Connection::class)->insert('s_articles_esd', [
                'articleID' => $product->getId(),
                'articledetailsID' => $variant->getId(),
                'file' => 'n5.pdf',
                'serials' => 0,
                'notification' => 0,
                'maxdownloads' => 0,
                'datum' => '2026-01-01 00:00:00',
            ]);
        }

        return $product;
    }

    private static function inDays(int $days): string
    {
        return (new DateTimeImmutable('+' . $days . ' days'))->format('Y-m-d');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function products(): array
    {
        return [
            'n5-weeks' => ['shippingTime' => '2-3 Wochen'],
            'n5-none' => [],
            'n5-sold-out' => ['shippingTime' => '1', 'lastStock' => true],
            'n5-text' => ['shippingTime' => 'auf Anfrage'],
            'n5-five' => ['shippingTime' => '5'],
            'n5-release' => ['inStock' => 10, 'releaseDate' => self::inDays(4)],
            'n5-stock' => ['inStock' => 10, 'shippingTime' => '9'],
            'n5-esd' => ['shippingTime' => '9', 'esd' => true],
            'n5-two' => ['shippingTime' => '2-3'],
        ];
    }

    /**
     * @param array<string, mixed> $products
     * @param list<string>         $expected
     */
    private function assertOrder(array $products, array $expected, SortingInterface ...$sortings): void
    {
        $result = $this->search($products, $expected, null, [], [], $sortings);
        $this->assertSearchResultSorting($result, $expected);
    }
}
