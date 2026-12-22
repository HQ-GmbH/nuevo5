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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Shop\ShopAddress;
use Nuevo5\AdminApi\Shop\ShopData;
use Nuevo5\AdminApi\Shop\ShopUsages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShopAddressTest extends TestCase
{
    public function testHosts(): void
    {
        foreach (['shop.example', 'www.shop.example', 'localhost', 'localhost:8080', 'xn--mnchen-3ya.example', '127.0.0.1', '1a-shop.example'] as $host) {
            static::assertTrue(ShopAddress::isHost($host), $host);
        }
        foreach (['', 'https://shop.example', 'shop.example/', 'shop.example/en', 'Shop.example', 'münchen.example', 'shop example', '-shop.example', 'shop..example', 'shop.example:', "shop.example\n", 'shop.example:0', str_repeat('a', 64) . '.example'] as $host) {
            static::assertFalse(ShopAddress::isHost($host), $host);
        }
    }

    public function testPaths(): void
    {
        foreach (['/en', '/shop/en', '/de-at', '/v1.2'] as $path) {
            static::assertTrue(ShopAddress::isPath($path), $path);
        }
        foreach (['', '/', 'en', '/en/', '//en', '/en?x=1', '/en#x', '/../en', '/en/..', '/e n', "/en\n"] as $path) {
            static::assertFalse(ShopAddress::isPath($path), $path);
        }
    }

    public function testReservedPaths(): void
    {
        $paths = new AdminPaths(['path' => 'verwaltung']);
        static::assertSame([true, true, true, false], array_map($paths->isReserved(...), ['verwaltung', 'admin-api', 'backend', 'en']));
    }

    public function testUrl(): void
    {
        $main = self::shop(1, ['host' => 'shop.example', 'secure' => true]);
        $installed = self::shop(2, ['host' => 'shop.example', 'basePath' => '/shop']);
        static::assertSame('https://shop.example/', ShopAddress::url($main, null));
        static::assertSame('http://shop.example/shop/', ShopAddress::url($installed, null));
        // Host, protocol and base path of the main shop, never its own columns
        static::assertSame('https://shop.example/en/', ShopAddress::url(self::shop(3, ['mainId' => 1, 'host' => 'old.example', 'baseUrl' => '/en']), $main));
        static::assertSame('http://shop.example/shop/', ShopAddress::url(self::shop(3, ['mainId' => 2]), $installed));
        static::assertNull(ShopAddress::url(self::shop(4), null));
    }

    /**
     * @return iterable<string, array{0: string|null, 1: array<string, mixed>, 2: array<string, mixed>, 3?: array<string, mixed>}>
     */
    public static function neighbours(): iterable
    {
        yield 'other host' => [null, ['host' => 'a.example'], ['host' => 'b.example']];
        yield 'same host' => ['host address_taken', ['host' => 'a.example'], ['host' => 'a.example']];
        yield 'same host in other letters' => ['host address_taken', ['host' => 'a.example'], ['host' => 'A.example']];
        yield 'same host, other path' => [null, ['host' => 'a.example', 'baseUrl' => '/en'], ['host' => 'a.example']];
        yield 'same host, same path' => ['baseUrl address_taken', ['host' => 'a.example', 'baseUrl' => '/en'], ['host' => 'a.example', 'baseUrl' => '/en']];
        yield 'virtual path is the base path of the other' => ['host address_taken', ['host' => 'a.example', 'basePath' => '/shop'], ['host' => 'a.example', 'basePath' => '/shop', 'baseUrl' => '/shop']];
        yield 'other shop inactive' => [null, ['host' => 'a.example'], ['host' => 'a.example', 'active' => false]];
        yield 'changed shop inactive' => [null, ['host' => 'a.example', 'active' => false], ['host' => 'a.example']];
        yield 'host is an alias of the other' => ['host host_is_alias', ['host' => 'a.example'], ['host' => 'b.example', 'aliases' => ['c.example', 'a.example']]];
        yield 'host is an alias in other letters' => ['host host_is_alias', ['host' => 'a.example'], ['host' => 'b.example', 'aliases' => ['A.example']]];
        yield 'alias is the host of the other in other letters' => ['aliases alias_taken', ['host' => 'a.example', 'aliases' => ['b.example']], ['host' => 'B.example']];
        yield 'alias is the host of the other' => ['aliases alias_taken', ['host' => 'a.example', 'aliases' => ['b.example']], ['host' => 'b.example']];
        yield 'alias of both' => ['aliases alias_taken', ['host' => 'a.example', 'aliases' => ['c.example']], ['host' => 'b.example', 'aliases' => ['c.example']]];
        yield 'language shop with the path of a main shop' => ['baseUrl address_taken', ['mainId' => 9, 'baseUrl' => '/en'], ['host' => 'main.example', 'baseUrl' => '/en']];
        yield 'language shop without a path' => [null, ['mainId' => 9], ['mainId' => 9]];
        yield 'language shop moves with its main shop' => ['host address_taken', ['host' => 'a.example', 'baseUrl' => '/de'], ['host' => 'a.example', 'baseUrl' => '/en'], ['mainId' => 1, 'baseUrl' => '/en']];
    }

    /**
     * @param array<string, mixed>      $changed
     * @param array<string, mixed>      $other
     * @param array<string, mixed>|null $languageShop
     */
    #[DataProvider('neighbours')]
    public function testConflict(?string $expected, array $changed, array $other, ?array $languageShop = null): void
    {
        $shops = [9 => self::shop(9, ['host' => 'main.example']), 1 => self::shop(1, $changed), 2 => self::shop(2, $other)];
        if ($languageShop !== null) {
            $shops[3] = self::shop(3, $languageShop);
        }
        $conflict = ShopAddress::conflict($shops, 1);
        static::assertSame($expected, $conflict !== null ? $conflict['field'] . ' ' . $conflict['code'] : null);
        if ($conflict !== null) {
            static::assertSame(2, $conflict['shop']->id);
        }
    }

    public function testNewShopHasNoIdYet(): void
    {
        $shops = [0 => self::shop(0, ['host' => 'new.example']), 1 => self::shop(1, ['host' => 'shop.example'])];
        static::assertNull(ShopAddress::conflict($shops, 0));
    }

    public function testShopsOfCustomerStreams(): void
    {
        $conditions = json_encode([
            'Shopware\Bundle\CustomerSearchBundle\Condition\OrderedInShopCondition' => ['shopIds' => [3, '4']],
            'Shopware\Bundle\CustomerSearchBundle\Condition\NotRegisteredInShopCondition' => ['shopIds' => [4, 5]],
            'Shopware\Bundle\CustomerSearchBundle\Condition\HasOrderCountCondition' => ['minimumOrderCount' => 7],
        ], \JSON_THROW_ON_ERROR);
        static::assertSame([3, 4, 5], ShopUsages::streamShopIds($conditions));
        static::assertSame([], ShopUsages::streamShopIds('no JSON'));
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function shop(int $id, array $values = []): ShopData
    {
        return new ShopData(...$values + [
            'id' => $id, 'default' => false, 'mainId' => null, 'name' => 'Shop ' . $id, 'title' => '', 'position' => 0, 'active' => true,
            'host' => '', 'basePath' => '', 'baseUrl' => '', 'aliases' => [], 'secure' => false, 'templateId' => 1, 'documentTemplateId' => 1,
            'categoryId' => 1, 'localeId' => 1, 'currencyId' => 1, 'customerGroupId' => 1, 'fallbackId' => null, 'customerScope' => false,
            'currencyIds' => [], 'pageGroupIds' => [],
        ]);
    }
}
