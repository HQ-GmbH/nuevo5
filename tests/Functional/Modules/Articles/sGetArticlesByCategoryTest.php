<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-24; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Modules\Articles;

use Enlight_Components_Test_TestCase;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use sArticles;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;

class sGetArticlesByCategoryTest extends Enlight_Components_Test_TestCase
{
    /**
     * Module instance
     *
     * @var sArticles
     */
    protected $module;

    /**
     * Test set up method
     */
    protected function setUp(): void
    {
        parent::setUp();
        Shopware()->Front()->setRequest(new Enlight_Controller_Request_RequestTestCase());
        $this->module = Shopware()->Modules()->Articles();
    }

    public function testGetArticles(): void
    {
        $categories = [5, 6, 8, 12, 13, 14, 15, 31];
        foreach ($categories as $id => $expected) {
            $data = $this->module->sGetArticlesByCategory($id);
            static::assertIsArray($data);

            foreach ($data['sArticles'] as $key => $article) {
                static::assertSame($key, $article['ordernumber']);
            }
        }
    }

    /**
     * Subscribers can load data for all products of a category with one query
     */
    public function testAllProductsAreAnnouncedBeforeTheyAreConverted(): void
    {
        $calls = [];
        $list = new Enlight_Event_Handler_Default('Legacy_Struct_Converter_Convert_List_Product_List', static function (Enlight_Event_EventArgs $args) use (&$calls): void {
            foreach ((array) $args->get('products') as $product) {
                static::assertInstanceOf(ListProduct::class, $product);
                $calls[] = 'list ' . $product->getNumber();
            }
        });
        $single = new Enlight_Event_Handler_Default('Legacy_Struct_Converter_Convert_List_Product', static function (Enlight_Event_EventArgs $args) use (&$calls): void {
            $calls[] = 'product ' . $args->get('product')->getNumber();
        });
        $events = Shopware()->Events();
        $events->registerListener($list);
        $events->registerListener($single);
        try {
            $data = $this->module->sGetArticlesByCategory(5);
        } finally {
            $events->removeListener($list);
            $events->removeListener($single);
        }

        static::assertIsArray($data);
        $numbers = array_map('strval', array_keys($data['sArticles']));
        static::assertGreaterThan(1, \count($numbers));
        static::assertSame(
            array_merge(
                array_map(static fn (string $number): string => 'list ' . $number, $numbers),
                array_map(static fn (string $number): string => 'product ' . $number, $numbers)
            ),
            $calls
        );
    }
}
