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

namespace Shopware\Tests\Unit\Bundle\StoreFrontBundle\Service;

use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StoreFrontBundle\Gateway\ShopGatewayInterface;
use Shopware\Bundle\StoreFrontBundle\Gateway\ShopPageChildrenGatewayInterface;
use Shopware\Bundle\StoreFrontBundle\Gateway\ShopPageGatewayInterface;
use Shopware\Bundle\StoreFrontBundle\Service\Core\ShopPageService;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopPage;

class ShopPageServiceTest extends TestCase
{
    public function testPagesWithAndWithoutParent(): void
    {
        $page = $this->page(1);
        $child = $this->page(2);
        $child->setParentId(1);

        $pages = static::createStub(ShopPageGatewayInterface::class);
        $pages->method('getList')->willReturnOnConsecutiveCalls([1 => $page, 2 => $child], [1 => $page]);
        $shops = static::createStub(ShopGatewayInterface::class);
        $shops->method('getList')->willReturn([]);
        $children = static::createStub(ShopPageChildrenGatewayInterface::class);
        $children->method('getList')->willReturn([$child]);

        $notices = [];
        set_error_handler(static function (int $level, string $message) use (&$notices): bool {
            $notices[] = $message;

            return true;
        });
        try {
            $list = (new ShopPageService($pages, $shops, $children))->getList([1, 2], static::createStub(ShopContextInterface::class));
        } finally {
            restore_error_handler();
        }

        static::assertSame([], $notices);
        static::assertNull($list[1]->getParent());
        static::assertSame($page, $list[2]->getParent());
        static::assertSame([$child], $list[1]->getChildren());
    }

    public function testShopsOfThePages(): void
    {
        $shops = [];
        foreach ([1, 2, 5] as $id) {
            $shops[$id] = new Shop();
            $shops[$id]->setId($id);
        }
        $pages = [1 => $this->page(1), 2 => $this->page(2), 3 => $this->page(3)];
        $pages[1]->setShopIds([2]);
        $pages[2]->setShopIds([5, 1]);

        $pageGateway = static::createStub(ShopPageGatewayInterface::class);
        $pageGateway->method('getList')->willReturnOnConsecutiveCalls($pages, []);
        $shopGateway = $this->createMock(ShopGatewayInterface::class);
        $shopGateway->expects(static::once())->method('getList')->with([2, 5, 1])->willReturn($shops);
        $children = static::createStub(ShopPageChildrenGatewayInterface::class);
        $children->method('getList')->willReturn([]);

        (new ShopPageService($pageGateway, $shopGateway, $children))->getList([1, 2, 3], static::createStub(ShopContextInterface::class));

        static::assertSame([2], array_keys($pages[1]->getShops()));
        static::assertSame([1, 5], array_keys($pages[2]->getShops()));
        static::assertSame([], $pages[3]->getShops());
    }

    private function page(int $id): ShopPage
    {
        $page = new ShopPage();
        $page->setId($id);
        $page->setShopIds([]);

        return $page;
    }
}
