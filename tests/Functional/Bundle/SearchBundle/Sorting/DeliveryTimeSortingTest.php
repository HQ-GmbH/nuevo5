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
use Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNameSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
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
