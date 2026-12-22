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

use Nuevo5\Components\DeliveryTime\DeliveryTimeKey;
use ONGR\ElasticsearchDSL\Search;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundleES\HandlerInterface;
use Shopware\Bundle\SearchBundleES\SortingHandler\DeliveryTimeSortingHandler;
use Shopware\Bundle\SearchBundleES\SortingHandler\ManufacturerSortingHandler;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * Requests of the sortings by manufacturer and delivery time. The script itself needs a running Elasticsearch.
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
