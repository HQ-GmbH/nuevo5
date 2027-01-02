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

namespace Shopware\Tests\Functional\Core;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Enlight_Controller_Request_RequestHttp;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\EmotionBundle\ComponentHandler\ArticleComponentHandler;
use Shopware\Bundle\EmotionBundle\ComponentHandler\ArticleSliderComponentHandler;
use Shopware\Bundle\EmotionBundle\ComponentHandler\ComponentHandlerInterface;
use Shopware\Bundle\EmotionBundle\Struct\Collection\ResolvedDataCollection;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\EmotionBundle\Struct\ElementConfig;
use Shopware\Bundle\ESIndexingBundle\Product\ProductListingPriceLoader;
use Shopware\Bundle\SearchBundle\BatchProductSearchResult;
use Shopware\Bundle\SearchBundleDBAL\ListingPriceTableInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ListProductServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\Product\Price;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\Random;
use Shopware\Tests\Functional\Bundle\StoreFrontBundle\Helper;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Products with graduated prices of their own and a price group: the product page shows the prices the basket calculates.
 */
class PriceGroupGraduationTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const NUMBER = 'n5-price-group';

    private Connection $connection;

    /**
     * @var array<string, mixed>
     */
    private array $system = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $system = $this->getContainer()->get('modules')->Basket()->sSYSTEM;
        $this->system = ['sCurrency' => $system->sCurrency, 'sUSERGROUP' => $system->sUSERGROUP, 'sUSERGROUPDATA' => $system->sUSERGROUPDATA];
        $this->getContainer()->get('session')->offsetUnset('sUserId');
    }

    protected function tearDown(): void
    {
        $system = $this->getContainer()->get('modules')->Basket()->sSYSTEM;
        foreach ($this->system as $name => $value) {
            $system->$name = $value;
        }
        $this->getContainer()->get('config')->offsetSet('useLastGraduationForCheapestPrice', null);
        parent::tearDown();
    }

    /**
     * Rows of prices are [customer group, from, to, net price], discounts are [customer group, from, percent].
     *
     * @return array<string, array{0: list<array{string, int, string, float}>, 1: list<array{string, int, float}>, 2?: string, 3?: int, 4?: int, 5?: array{int, float}}>
     */
    public static function products(): array
    {
        $net = static fn (float $gross): float => $gross / 1.19;
        $two = [['EK', 1, '9', $net(10)], ['EK', 10, 'beliebig', $net(8)]];
        $merchants = [...$two, ['H', 1, '4', 9.99], ['H', 5, 'beliebig', 7.77]];

        return [
            'same limits' => [$two, [['EK', 10, 10.0]]],
            'discount from one piece on' => [$two, [['EK', 1, 5.0]]],
            'limits between each other' => [[['EK', 1, '4', $net(10)], ['EK', 5, '19', $net(9)], ['EK', 20, 'beliebig', $net(8)]], [['EK', 3, 5.0], ['EK', 10, 12.5], ['EK', 30, 20.0]]],
            'cents that depend on the order of rounding' => [[['EK', 1, '4', 8.39], ['EK', 5, 'beliebig', 7.77]], [['EK', 1, 15.0], ['EK', 8, 17.25]]],
            'same percentage twice' => [$two, [['EK', 3, 5.0], ['EK', 6, 10.0], ['EK', 12, 5.0]]],
            'last price stored first' => [array_reverse($two), [['EK', 10, 10.0]]],
            'gap between the prices' => [[['EK', 1, '4', $net(10)], ['EK', 7, 'beliebig', $net(8)]], [['EK', 10, 10.0]]],
            'minimum purchase' => [$two, [['EK', 1, 5.0], ['EK', 12, 10.0]], 'EK', 1, 5],
            'minimum purchase leaves the last price' => [$two, [['EK', 10, 10.0]], 'EK', 1, 10],
            'minimum purchase above all limits' => [$two, [['EK', 1, 5.0], ['EK', 3, 7.5]], 'EK', 1, 12],
            'minimum purchase, discount later' => [$two, [['EK', 1, 5.0], ['EK', 20, 12.5]], 'EK', 1, 10],
            'minimum purchase, single price' => [[['EK', 1, 'beliebig', $net(10)]], [['EK', 1, 5.0], ['EK', 10, 10.0]], 'EK', 1, 5],
            'minimum purchase, no discount for the customer group' => [$two, [['H', 1, 10.0]], 'EK', 1, 10],
            'no discount for the customer group' => [$two, [['H', 1, 10.0]]],
            'merchants, net' => [$merchants, [['EK', 10, 10.0], ['H', 1, 3.0], ['H', 10, 15.0]], 'H'],
            'merchants with prices of the shop customers' => [$two, [['EK', 10, 10.0], ['H', 5, 15.0]], 'H'],
            'discount of the customer group' => [$merchants, [['H', 5, 15.0]], 'H', 1, 1, [1, 7.5]],
            'single price' => [[['EK', 1, 'beliebig', $net(10)]], [['EK', 1, 5.0], ['EK', 10, 12.5]]],
            'single price, discount later' => [[['EK', 1, 'beliebig', $net(10)]], [['EK', 5, 5.0]]],
            'single price, same percentage twice' => [[['EK', 1, 'beliebig', $net(10)]], [['EK', 1, 5.0], ['EK', 6, 10.0], ['EK', 12, 5.0]]],
            'single price, cents that depend on the order of rounding' => [[['EK', 1, 'beliebig', 8.39]], [['EK', 1, 15.0], ['EK', 8, 17.25]]],
            'single price, merchants' => [[['H', 1, 'beliebig', 9.9841], ['EK', 1, 'beliebig', 20.0]], [['H', 1, 15.0]], 'H'],
            'single price, half a cent' => [[['EK', 1, 'beliebig', $net(10.3)]], [['EK', 1, 5.0]]],
            'no discount, US dollar, close to half a cent' => [[['EK', 1, 'beliebig', 6.3865546218487]], [['EK', 1, 0.0]], 'EK', 2],
            'single price, US dollar' => [[['EK', 1, 'beliebig', $net(7.33)]], [['EK', 1, 4.9], ['EK', 3, 15.0]], 'EK', 2],
            'US dollar' => [$two, [['EK', 5, 12.5]], 'EK', 2],
        ];
    }

    /**
     * @param list<array{string, int, string, float}> $prices
     * @param list<array{string, int, float}>         $discounts
     * @param array{int, float}|null                  $group     mode and discount
     */
    #[DataProvider('products')]
    public function testProductPageShowsThePricesOfTheBasket(array $prices, array $discounts, string $customerGroup = 'EK', int $currency = 1, int $minPurchase = 1, ?array $group = null): void
    {
        $this->createProduct($prices, $discounts, $minPurchase);
        if ($group !== null) {
            $this->connection->update('s_core_customergroups', ['mode' => $group[0], 'discount' => $group[1]], ['groupkey' => $customerGroup]);
        }
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, $currency, $customerGroup);
        $shown = $this->shownPrices($this->product($context));
        static::assertSame($minPurchase, array_key_first($shown));

        $expected = [];
        $page = [];
        foreach (range($minPurchase, 32) as $quantity) {
            $expected[$quantity] = $this->basketPrice($quantity, $context);
            foreach ($shown as $from => $price) {
                if ($from <= $quantity) {
                    $page[$quantity] = $price;
                }
            }
        }
        static::assertSame($expected, $page);
    }

    /**
     * What a list shows, what its filter and sorting use, and what the search server stores.
     *
     * @param list<array{string, int, string, float}> $prices
     * @param list<array{string, int, float}>         $discounts
     * @param array{int, float}|null                  $group     mode and discount
     */
    #[DataProvider('products')]
    public function testListsShowThePriceOfTheBasketForOnePiece(array $prices, array $discounts, string $customerGroup = 'EK', int $currency = 1, int $minPurchase = 1, ?array $group = null): void
    {
        $productId = $this->createProduct($prices, $discounts);
        if ($group !== null) {
            $this->connection->update('s_core_customergroups', ['mode' => $group[0], 'discount' => $group[1]], ['groupkey' => $customerGroup]);
        }
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, $currency, $customerGroup);
        $variantId = (int) $this->connection->fetchOne('SELECT id FROM s_articles_details WHERE ordernumber = ?', [self::NUMBER]);
        $filter = $this->getContainer()->get(ListingPriceTableInterface::class)->get($context)
            ->andWhere('product.id = ' . $productId)->executeQuery()->fetchAssociative();
        static::assertIsArray($filter);
        $index = $this->getContainer()->get(ProductListingPriceLoader::class)->load([$productId => [$variantId => []]], [$context], null);

        $expected = $this->basketPrice(1, $context);
        static::assertSame($expected, $this->product($context)->getListingPrice()?->getCalculatedPrice(), 'list');
        static::assertSame($expected, (float) $filter['cheapest_price'], 'filter and sorting');
        static::assertSame([$expected], array_values($index[$variantId]['product']), 'search server');
    }

    /**
     * With "calculateCheapestPriceWithMinPurchase" lists show the price of the minimum purchase.
     */
    public function testListsWithMinimumPurchaseUseTheSamePriceEverywhere(): void
    {
        $productId = $this->createProduct([['EK', 1, 'beliebig', 7.01]], [['EK', 1, 15.0]], 3);
        $this->getContainer()->get('config')->offsetSet('calculateCheapestPriceWithMinPurchase', true);
        try {
            $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK');
            $filter = $this->getContainer()->get(ListingPriceTableInterface::class)->get($context)
                ->andWhere('product.id = ' . $productId)->executeQuery()->fetchAssociative();
            static::assertIsArray($filter);
            static::assertSame(21.28, $this->product($context)->getListingPrice()?->getCalculatedPrice());
            static::assertSame(21.28, (float) $filter['cheapest_price']);
        } finally {
            $this->getContainer()->get('config')->offsetSet('calculateCheapestPriceWithMinPurchase', null);
        }
    }

    public function testExampleOfTheSettings(): void
    {
        $this->createProduct(...self::products()['same limits']);
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK');

        static::assertSame([1 => 10.0, 10 => 7.2], $this->shownPrices($this->product($context)));
        static::assertSame(7.2, $this->basketPrice(10, $context));
    }

    public function testListsKeepTheirPriceUnlessTheLastGraduationIsSwitchedOn(): void
    {
        $context = $this->getContainer()->get(ContextServiceInterface::class);
        $this->createProduct(...self::products()['same limits']);
        foreach ([[false, 10.0], [true, 7.2]] as [$lastGraduation, $price]) {
            $this->getContainer()->get('config')->offsetSet('useLastGraduationForCheapestPrice', $lastGraduation);
            $product = $this->product($context->createShopContext(1, 1, 'EK'));
            static::assertSame($price, round((float) $product->getListingPrice()?->getCalculatedPrice(), 2));
            static::assertTrue($product->displayFromPrice());
        }

        // One discount from the first piece on: the list has always shown a single price
        $this->connection->update('s_core_pricegroups_discounts', ['discountstart' => 1], ['groupID' => (int) $this->connection->fetchOne('SELECT pricegroupID FROM s_articles a INNER JOIN s_articles_details d ON d.articleID = a.id WHERE d.ordernumber = ?', [self::NUMBER])]);
        foreach ([[false, 9.0], [true, 7.2]] as [$lastGraduation, $price]) {
            $this->getContainer()->get('config')->offsetSet('useLastGraduationForCheapestPrice', $lastGraduation);
            $product = $this->product($context->createShopContext(1, 1, 'EK'));
            static::assertSame($price, round((float) $product->getListingPrice()?->getCalculatedPrice(), 2));
            static::assertSame($lastGraduation, $product->displayFromPrice());
            static::assertSame([1 => 9.0, 10 => 7.2], $this->shownPrices($product));
        }
    }

    public function testMinimumPurchaseLeavesOnePrice(): void
    {
        [$prices, $discounts] = self::products()['same limits'];
        $this->createProduct($prices, $discounts, 10);
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK');
        $product = $this->product($context);

        static::assertSame([10 => 7.2], $this->shownPrices($product));
        static::assertFalse($product->displayFromPrice());
    }

    /**
     * @return array<string, array{int, bool, float, bool}>
     */
    public static function shoppingWorldPrices(): array
    {
        return [
            'discount from one piece on' => [1, false, 9.0, false],
            'discount from one piece on, last graduation' => [1, true, 7.2, true],
            'discount from ten pieces on' => [10, false, 10.0, true],
            'discount from ten pieces on, last graduation' => [10, true, 7.2, true],
        ];
    }

    #[DataProvider('shoppingWorldPrices')]
    public function testVariantInShoppingWorld(int $discountStart, bool $lastGraduation, float $price, bool $from): void
    {
        $this->createProduct(self::products()['same limits'][0], [['EK', $discountStart, 10.0]]);
        $this->getContainer()->get('config')->offsetSet('useLastGraduationForCheapestPrice', $lastGraduation);
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK');
        $elements = [
            [$this->getContainer()->get(ArticleComponentHandler::class), ['article_type' => ArticleComponentHandler::TYPE_STATIC_VARIANT, 'variant' => self::NUMBER]],
            [$this->getContainer()->get(ArticleSliderComponentHandler::class), [ArticleSliderComponentHandler::SLIDER_TYPE_KEY => ArticleSliderComponentHandler::TYPE_STATIC_VARIANT, ArticleSliderComponentHandler::SELECTED_VARIANTS => '|' . self::NUMBER . '|']],
        ];
        foreach ($elements as [$handler, $settings]) {
            $config = new ElementConfig();
            foreach ($settings as $name => $value) {
                $config->set($name, $value);
            }
            $element = new Element();
            $element->setId(1);
            $element->setConfig($config);
            $collection = new ResolvedDataCollection();
            $collection->setBatchResult(new BatchProductSearchResult([ComponentHandlerInterface::CRITERIA_KEY . '1' => [self::NUMBER => $this->product($context)]]));
            $handler->handle($collection, $element, $context);
            $product = $element->getData()->get('product') ?? $element->getData()->get('products')[self::NUMBER];

            static::assertInstanceOf(ListProduct::class, $product);
            static::assertSame($price, round((float) $product->getListingPrice()?->getCalculatedPrice(), 2), $handler::class);
            static::assertSame($from, $product->displayFromPrice(), $handler::class);
        }
    }

    public function testBasePriceAndPseudoPriceBelongToTheGraduation(): void
    {
        $this->createProduct(...self::products()['same limits']);
        $this->connection->executeStatement('UPDATE s_articles_details SET purchaseunit = 0.5, referenceunit = 1, unitID = 1 WHERE ordernumber = ?', [self::NUMBER]);
        $this->connection->executeStatement('UPDATE s_articles_prices p INNER JOIN s_articles_details d ON d.id = p.articledetailsID SET p.pseudoprice = IF(p.`from` = 1, 12, 11) / 1.19 WHERE d.ordernumber = ?', [self::NUMBER]);
        $prices = $this->product($this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK'))->getPrices();

        static::assertSame([20.0, 14.4], array_map(static fn (Price $price): float => round((float) $price->getCalculatedReferencePrice(), 2), $prices));
        static::assertSame([12.0, 11.0], array_map(static fn (Price $price): float => round((float) $price->getCalculatedPseudoPrice(), 2), $prices));
    }

    public function testChangedPriceOfAPluginIsKept(): void
    {
        $this->createProduct(...self::products()['same limits']);
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, 1, 'EK');
        $product = $this->product($context);
        $product->getPriceRules()[1]->setPrice(5 / 1.19);
        $this->getContainer()->get('shopware_storefront.price_calculation_service')->calculateProduct($product, $context);

        static::assertSame([1 => 10.0, 10 => 5.0], $this->shownPrices($product));
    }

    public function testStructuredDataOfTheProductPage(): void
    {
        $id = $this->createProduct(...self::products()['same limits']);
        $page = $this->dispatch('/detail/index/sArticle/' . $id)->getBody();
        static::assertIsString($page);

        static::assertStringContainsString('<meta itemprop="lowPrice" content="7.2"/>', $page);
        static::assertStringContainsString('<meta itemprop="highPrice" content="10"/>', $page);
        static::assertStringContainsString('<meta itemprop="offerCount" content="2"/>', $page);
        static::assertStringContainsString('<meta itemprop="price" content="7.2" />', $page);
    }

    /**
     * @param list<array{string, int, string, float}> $prices
     * @param list<array{string, int, float}>         $discounts
     */
    private function createProduct(array $prices, array $discounts, int $minPurchase = 1): int
    {
        $helper = new Helper($this->getContainer());
        $product = $helper->createProduct([
            'name' => 'n5 price group', 'active' => true, 'taxId' => 1, 'supplierId' => 2, 'categories' => [['id' => 10]],
            'priceGroupActive' => true,
            'priceGroupId' => $helper->createPriceGroup(array_map(static fn (array $row): array => ['key' => $row[0], 'quantity' => $row[1], 'discount' => $row[2]], $discounts))->getId(),
            'mainDetail' => [
                'number' => self::NUMBER, 'active' => true, 'inStock' => 999, 'minPurchase' => $minPurchase,
                'prices' => [['customerGroupKey' => 'EK', 'from' => 1, 'to' => 'beliebig', 'price' => 1]],
            ],
        ]);
        $variant = (int) $this->connection->fetchOne('SELECT id FROM s_articles_details WHERE ordernumber = ?', [self::NUMBER]);
        // Directly, to choose the order of the rows
        $this->connection->delete('s_articles_prices', ['articledetailsID' => $variant]);
        foreach ($prices as [$group, $from, $to, $price]) {
            $this->connection->insert('s_articles_prices', ['pricegroup' => $group, '`from`' => $from, '`to`' => $to, 'articleID' => $product->getId(), 'articledetailsID' => $variant, 'price' => $price]);
        }

        return (int) $product->getId();
    }

    private function product(ShopContextInterface $context): ListProduct
    {
        $product = $this->getContainer()->get(ListProductServiceInterface::class)->get(self::NUMBER, $context);
        static::assertInstanceOf(ListProduct::class, $product);

        return $product;
    }

    /**
     * @return array<int, float> by quantity
     */
    private function shownPrices(ListProduct $product): array
    {
        $prices = [];
        $next = null;
        foreach ($product->getPrices() as $price) {
            if ($next !== null) {
                static::assertSame($next, $price->getFrom(), 'no gap between the shown prices');
            }
            $next = $price->getTo() === null ? null : $price->getTo() + 1;
            $prices[$price->getFrom()] = round((float) $price->getCalculatedPrice(), 2);
        }
        static::assertNull($next, 'the last price has no end');

        return $prices;
    }

    private function basketPrice(int $quantity, ShopContextInterface $context): float
    {
        $this->getContainer()->get('front')->setRequest(new Enlight_Controller_Request_RequestHttp());
        $this->getContainer()->get('session')->offsetSet('sessionId', Random::getAlphanumericString(32));
        $basket = $this->getContainer()->get('modules')->Basket();
        $basket->sSYSTEM->sCurrency = $this->connection->fetchAssociative('SELECT * FROM s_core_currencies WHERE id = ?', [$context->getCurrency()->getId()]) ?: [];
        $basket->sSYSTEM->sUSERGROUP = $context->getCurrentCustomerGroup()->getKey();
        $basket->sSYSTEM->sUSERGROUPDATA = $this->connection->fetchAssociative('SELECT * FROM s_core_customergroups WHERE id = ?', [$context->getCurrentCustomerGroup()->getId()]) ?: [];
        $id = $basket->sAddArticle(self::NUMBER, $quantity);
        $row = $this->connection->fetchAssociative('SELECT price, quantity FROM s_order_basket WHERE id = ?', [$id]);
        static::assertIsArray($row);
        static::assertSame($quantity, (int) $row['quantity']);

        return round((float) $row['price'], 2);
    }
}
