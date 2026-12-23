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

use Elasticsearch\Client;
use Nuevo5\Components\DeliveryTime\DeliveryTimeKey;
use ONGR\ElasticsearchDSL\Search;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ESIndexingBundle\IndexFactoryInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\ShopIndex;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ManualSorting;
use Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductAttributeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNumberSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundleES\HandlerInterface;
use Shopware\Bundle\SearchBundleES\HandlerRegistry;
use Shopware\Bundle\SearchBundleES\ProductNumberSearch;
use Shopware\Bundle\SearchBundleES\SortingHandler\DeliveryTimeSortingHandler;
use Shopware\Bundle\SearchBundleES\SortingHandler\ManualSortingHandler;
use Shopware\Bundle\SearchBundleES\SortingHandler\ManufacturerSortingHandler;
use Shopware\Bundle\SearchBundleES\SortingHandler\ProductAttributeSortingHandler;
use Shopware\Bundle\SearchBundleES\SortingHandler\ProductNumberSortingHandler;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * Requests of the sortings by manufacturer, delivery time and number and the order of products they treat alike. The script itself needs a running Elasticsearch.
 */
class SortingHandlerTest extends TestCase
{
    public function testManufacturer(): void
    {
        $handler = new ManufacturerSortingHandler();
        static::assertTrue($handler->supports(new ManufacturerSorting()));
        static::assertFalse($handler->supports(new DeliveryTimeSorting()));
        static::assertSame([
            ['manufacturerSortName.keyword' => ['unmapped_type' => 'keyword', 'missing' => '_last', 'order' => 'desc']],
            ['manufacturer.id' => ['unmapped_type' => 'long', 'missing' => '_last', 'order' => 'asc']],
        ], $this->sort($handler, new ManufacturerSorting(SortingInterface::SORT_DESC)));
    }

    public function testDeliveryTime(): void
    {
        $handler = new DeliveryTimeSortingHandler();
        static::assertTrue($handler->supports(new DeliveryTimeSorting()));
        static::assertFalse($handler->supports(new ManufacturerSorting()));
        foreach ([[SortingInterface::SORT_ASC, 1], [SortingInterface::SORT_DESC, -1]] as [$direction, $sign]) {
            $sort = $this->sort($handler, new DeliveryTimeSorting($direction));
            static::assertCount(1, $sort);
            // Always ascending: the sign turns the days, not the products without delivery time
            static::assertSame('asc', $sort[0]['_script']['order']);
            static::assertSame('number', $sort[0]['_script']['type']);
            static::assertSame([
                'today' => intdiv((int) strtotime(date('Y-m-d') . ' UTC'), 86400),
                'sign' => $sign,
                'maxDays' => DeliveryTimeKey::MAX_DAYS,
                'none' => DeliveryTimeKey::NONE,
            ], $sort[0]['_script']['script']['params']);
        }
    }

    public function testProductNumber(): void
    {
        static::assertSame([
            ['numberSortName.sort' => ['unmapped_type' => 'keyword', 'missing' => '_last', 'order' => 'desc']],
            ['number.raw' => ['order' => 'desc']],
        ], $this->sort(new ProductNumberSortingHandler(), new ProductNumberSorting(SortingInterface::SORT_DESC)));
    }

    /**
     * Products without a value come first in the database (NULL), those without a position at 99999.
     */
    public function testMissingValues(): void
    {
        foreach ([SortingInterface::SORT_ASC => '_first', SortingInterface::SORT_DESC => '_last'] as $direction => $missing) {
            $order = strtolower($direction);
            static::assertSame([
                ['attributes.core.attr1.raw' => ['unmapped_type' => 'keyword', 'missing' => $missing, 'order' => $order]],
                ['attributes.core.attr1' => ['missing' => $missing, 'order' => $order]],
            ], $this->sort(new ProductAttributeSortingHandler(), new ProductAttributeSorting('attr1', $direction)));
        }

        $criteria = (new Criteria())->addBaseCondition(new CategoryCondition([3]));
        $search = new Search();
        (new ManualSortingHandler())->handle(new ManualSorting(SortingInterface::SORT_DESC), $criteria, $search, static::createStub(ShopContextInterface::class));
        static::assertSame(99999, $search->toArray()['sort'][0]['manualSorting.position']['missing']);
    }

    /**
     * The id of the variant decides as in the database; without a sorting the sitemap needs the products by their id.
     */
    public function testLastSorting(): void
    {
        $variant = ['variantId' => ['order' => 'asc']];
        $sorted = (new Criteria())->addSorting(new ManufacturerSorting());
        static::assertSame($variant, \array_slice($this->request($sorted), -1)[0]);
        static::assertNotContains(['id' => ['order' => 'asc']], $this->request($sorted));
        static::assertSame([['id' => ['order' => 'asc']], $variant], $this->request(new Criteria()));
    }

    /**
     * @return list<array<string, mixed>> sort of the request sent to the search server
     */
    private function request(Criteria $criteria): array
    {
        $sort = [];
        $client = static::createStub(Client::class);
        $client->method('search')->willReturnCallback(static function (array $request) use (&$sort): array {
            $sort = $request['body']['sort'];

            return ['hits' => ['total' => 0, 'hits' => []]];
        });
        $indices = static::createStub(IndexFactoryInterface::class);
        $indices->method('createShopIndex')->willReturn(new ShopIndex('index', new Shop(), 'product'));
        $handlers = static::createStub(HandlerRegistry::class);
        $handlers->method('getHandler')->willReturn(new ManufacturerSortingHandler());
        $handlers->method('getHandlers')->willReturn([]);
        $context = static::createStub(ShopContextInterface::class);
        $context->method('getShop')->willReturn(new Shop());
        (new ProductNumberSearch($client, $indices, $handlers))->search($criteria, $context);

        return $sort;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sort(HandlerInterface $handler, SortingInterface $sorting): array
    {
        $search = new Search();
        $handler->handle($sorting, new Criteria(), $search, static::createStub(ShopContextInterface::class));

        return $search->toArray()['sort'];
    }
}
