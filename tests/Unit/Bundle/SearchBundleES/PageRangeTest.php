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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ESIndexingBundle\IndexFactoryInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\ShopIndex;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundleES\HandlerRegistry;
use Shopware\Bundle\SearchBundleES\ProductNumberSearch;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * "from" and "size" of the request never leave the range that the search server allows ("max_result_window").
 */
class PageRangeTest extends TestCase
{
    #[DataProvider('ranges')]
    public function testRange(int|string|null $window, ?int $offset, ?int $limit, ?int $from, ?int $size): void
    {
        $body = [];
        $client = static::createStub(Client::class);
        $client->method('search')->willReturnCallback(static function (array $request) use (&$body): array {
            $body = $request['body'];

            return ['hits' => ['total' => 30000, 'hits' => []]];
        });
        $indices = static::createStub(IndexFactoryInterface::class);
        $indices->method('createShopIndex')->willReturn(new ShopIndex('index', new Shop(), 'product'));
        $handlers = static::createStub(HandlerRegistry::class);
        $handlers->method('getHandlers')->willReturn([]);
        $context = static::createStub(ShopContextInterface::class);
        $context->method('getShop')->willReturn(new Shop());
        $criteria = (new Criteria())->limit($limit);
        if ($offset !== null) {
            $criteria->offset($offset);
        }

        $result = (new ProductNumberSearch($client, $indices, $handlers, null, $window))->search($criteria, $context);

        static::assertSame([$from, $size], [$body['from'] ?? null, $body['size'] ?? null]);
        static::assertSame(30000, $result->getTotalCount());
    }

    /**
     * @return iterable<string, array{int|string|null, int|null, int|null, int|null, int|null}>
     */
    public static function ranges(): iterable
    {
        yield 'no range' => [10000, null, null, null, null];
        yield 'first page' => [10000, 0, 12, 0, 12];
        yield 'all at once' => [10000, 0, 10000, 0, 10000];
        yield 'a page before the limit' => [10000, 9984, 12, 9984, 12];
        yield 'up to the limit' => [10000, 9988, 12, 9988, 12];
        yield 'beyond the limit' => [10000, 9996, 12, 9996, 4];
        yield 'beyond the limit, size of the server' => [10000, 9996, null, 9996, 4];
        yield 'behind the limit' => [10000, 10000, 12, 0, 0];
        yield 'far behind the limit' => [10000, 2147483640, 12, 0, 0];
        yield 'raised' => [20000, 10000, 12, 10000, 12];
        yield 'raised, as text' => ['20000', 19996, 12, 19996, 4];
        yield 'raised, behind the limit' => [20000, 20000, 12, 0, 0];
        yield 'not set' => [null, 10000, 12, 0, 0];
    }
}
