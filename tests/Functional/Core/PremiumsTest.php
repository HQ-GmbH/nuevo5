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

namespace Shopware\Tests\Functional\Core;

use Doctrine\DBAL\Connection;
use Enlight_Components_Session_Namespace;
use Enlight_Controller_Request_RequestHttp;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use sBasket;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\ProductIdCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductNumberSearchInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ListProductServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContext;
use Shopware\Components\Random;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use sMarketing;

/**
 * Premiums (s_addon_premiums) in the basket: sMarketing::sGetPremiums() and sBasket::sInsertPremium(),
 * also for inactive premium products.
 */
class PremiumsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private sMarketing $marketing;

    private sBasket $basket;

    private Enlight_Components_Session_Namespace $session;

    /**
     * @var list<array{0: ReflectionProperty, 1: object, 2: mixed}> replaced services with their original
     */
    private array $contextServices = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->getContainer()->get(Connection::class);
        $this->getContainer()->get('front')->setRequest(new Enlight_Controller_Request_RequestHttp());

        $marketing = $this->getContainer()->get('modules')->getModule('Marketing');
        static::assertInstanceOf(sMarketing::class, $marketing);
        $this->marketing = $marketing;
        $this->basket = $this->getContainer()->get('modules')->Basket();

        $this->session = $this->getContainer()->get('session');
        $this->session->offsetSet('sessionId', Random::getAlphanumericString(32));

        $currency = $this->connection->fetchAssociative("SELECT * FROM s_core_currencies WHERE currency LIKE 'EUR'");
        static::assertIsArray($currency);
        $this->basket->sSYSTEM->sCurrency = $currency;

        // Only the premiums of this test (rolled back after each test)
        $this->connection->executeStatement('DELETE FROM s_addon_premiums');
    }

    protected function tearDown(): void
    {
        foreach ($this->contextServices as [$property, $module, $service]) {
            $property->setValue($module, $service);
        }
        $this->contextServices = [];
        $this->getContainer()->get('front')->setRequest(new Enlight_Controller_Request_RequestHttp());
        $this->session->offsetSet('sessionId', null);

        parent::tearDown();
    }

    public function testPremiumWithActiveProduct(): void
    {
        $product = $this->getSimpleProduct();
        $this->createPremium($product['ordernumber']);

        $premiums = $this->marketing->sGetPremiums();

        static::assertCount(1, $premiums);
        static::assertSame(1, $premiums[0]['available']);
        static::assertSame($product['ordernumber'], $premiums[0]['sArticle']['ordernumber']);
        static::assertNotEmpty($premiums[0]['sArticle']['articleName']);
        static::assertNotEmpty($premiums[0]['sArticle']['linkDetails']);
        static::assertNotEmpty($premiums[0]['sArticle']['image']);
    }

    /**
     * The minimum order value of every premium is converted on its own, whatever its position in the list is.
     */
    public function testMinimumOrderValuesInAForeignCurrency(): void
    {
        $shopId = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext()->getShop()->getId();
        $simple = $this->getSimpleProduct();
        $variant = $this->getVariantProduct();
        $this->createPremium($simple['ordernumber'], 10.0);
        $this->createPremium($simple['ordernumber'], 20.0, $shopId);
        $this->createPremium($variant['ordernumber'], 30.0);
        $this->useForeignCurrency();
        $this->addProductToBasket($simple['ordernumber'], 45.0);

        $premiums = $this->marketing->sGetPremiums();

        static::assertSame(['20,00', '40,00', '60,00'], array_column($premiums, 'startprice'));
        static::assertSame([1, 1, 0], array_column($premiums, 'available'));
        static::assertSame('15,00', $premiums[2]['sDifference']);
    }

    /**
     * The basket uses the same minimum order value as the list above it.
     */
    public function testBasketChecksTheConvertedMinimumOrderValueAndTheShop(): void
    {
        $product = $this->getSimpleProduct();
        $variant = $this->getVariantProduct();
        $this->createPremium($product['ordernumber'], 20.0);
        $this->createPremium($variant['ordernumber'], 0.0, 987654);
        $this->useForeignCurrency();
        $request = $this->getContainer()->get('front')->Request();
        static::assertInstanceOf(Enlight_Controller_Request_RequestHttp::class, $request);

        // 30 is enough for the stored 20, but not for the 40 in the currency of the customer
        $this->addProductToBasket($product['ordernumber'], 30.0);
        $request->setQuery('sAddPremium', 'NUEVO5-PREMIUM-RESET');
        static::assertFalse($this->basket->sInsertPremium());
        $request->setQuery('sAddPremium', $product['ordernumber']);
        static::assertFalse($this->basket->sInsertPremium());

        // A premium of another shop is not shown and cannot be added either
        $request->setQuery('sAddPremium', $variant['ordernumber']);
        static::assertFalse($this->basket->sInsertPremium());

        $this->addProductToBasket($product['ordernumber'], 10.0);
        $this->addPremiumToBasket($product['ordernumber']);
        $request->setQuery('sAddPremium', null);
        static::assertTrue($this->basket->sInsertPremium());
        static::assertSame(1, $this->countPremiumPositions());

        // Below the value again: the next request removes the premium
        $this->connection->executeStatement('DELETE FROM s_order_basket WHERE sessionID = ? AND price = 10', [$this->session->get('sessionId')]);
        static::assertTrue($this->basket->sInsertPremium());
        static::assertSame(0, $this->countPremiumPositions());
    }

    public function testPremiumOfTheShopComesBeforeTheOneOfAllShops(): void
    {
        $product = $this->getSimpleProduct();
        $shopId = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext()->getShop()->getId();
        $this->createPremium($product['ordernumber']);
        $this->createPremium($product['ordernumber'], 0.0, $shopId);
        $this->connection->update('s_addon_premiums', ['ordernumber_export' => 'NUEVO5-ALL'], ['subshopID' => 0]);
        $this->connection->update('s_addon_premiums', ['ordernumber_export' => 'NUEVO5-SHOP'], ['subshopID' => $shopId]);

        $this->addPremiumToBasket($product['ordernumber']);

        static::assertSame('NUEVO5-SHOP', $this->connection->fetchOne(
            'SELECT ordernumber FROM s_order_basket WHERE sessionID = ? AND modus = 1',
            [$this->session->get('sessionId')]
        ));
    }

    public function testPremiumWithInactiveProductIsShownAndCanBeAddedToTheBasket(): void
    {
        $product = $this->getSimpleProduct();
        $this->createPremium($product['ordernumber']);
        $activePremiums = $this->marketing->sGetPremiums();
        static::assertCount(1, $activePremiums);

        $this->connection->update('s_articles', ['active' => 0], ['id' => $product['id']]);

        $premiums = $this->marketing->sGetPremiums();

        static::assertCount(1, $premiums);
        $premium = $premiums[0];
        static::assertSame(1, $premium['available']);
        static::assertSame($product['ordernumber'], $premium['sArticle']['ordernumber']);
        static::assertSame($product['id'], $premium['sArticle']['articleID']);
        static::assertSame($activePremiums[0]['sArticle']['articleName'], $premium['sArticle']['articleName']);
        static::assertSame('', $premium['sArticle']['linkDetails'], 'no link to the detail page of an inactive product');
        // Same cover as for the active product (premiums.tpl shows image.thumbnails)
        static::assertNotEmpty($premium['sArticle']['image']['source']);
        static::assertEquals($activePremiums[0]['sArticle']['image'], $premium['sArticle']['image']);
        static::assertCount(1, $premium['sVariants']);

        // The premium form sends the order number of the product (premiums.tpl, sAddPremium)
        $this->addPremiumToBasket($premium['sArticle']['ordernumber']);

        $position = $this->connection->fetchAssociative(
            'SELECT articleID, ordernumber, articlename, price FROM s_order_basket WHERE sessionID = ? AND modus = 1',
            [$this->session->get('sessionId')]
        );
        static::assertIsArray($position);
        static::assertSame($product['id'], (int) $position['articleID']);
        static::assertSame($product['ordernumber'], $position['ordernumber']);
        static::assertNotEmpty($position['articlename']);
        static::assertSame(0.0, (float) $position['price']);
    }

    public function testInactivePremiumProductStaysHiddenInTheShop(): void
    {
        $product = $this->getSimpleProduct();
        $this->createPremium($product['ordernumber']);
        static::assertSame(1, $this->countInShopCategory($product['id']));

        $this->connection->update('s_articles', ['active' => 0], ['id' => $product['id']]);
        static::assertCount(1, $this->marketing->sGetPremiums());

        $context = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext();

        // Listing and search (product number search), product boxes and detail data (list product service)
        static::assertSame(0, $this->countInShopCategory($product['id']));
        static::assertNull($this->getContainer()->get(ListProductServiceInterface::class)->get($product['ordernumber'], $context));
        static::assertFalse($this->getContainer()->get('modules')->Articles()->sGetPromotionById('fix', 0, $product['id']));

        // Not to be bought on its own
        static::assertFalse($this->basket->sAddArticle($product['ordernumber']));
        static::assertSame(
            0,
            (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM s_order_basket WHERE sessionID = ? AND modus = 0',
                [$this->session->get('sessionId')]
            )
        );
    }

    public function testPremiumWithInactiveVariantProductOffersItsVariants(): void
    {
        $product = $this->getVariantProduct();
        $this->createPremium($product['ordernumber']);
        $this->connection->update('s_articles', ['active' => 0], ['id' => $product['id']]);

        $premiums = $this->marketing->sGetPremiums();

        static::assertCount(1, $premiums);
        static::assertSame($product['ordernumber'], $premiums[0]['sArticle']['ordernumber']);
        static::assertGreaterThan(1, \count($premiums[0]['sVariants']));
    }

    public function testPremiumWithMissingProductIsNotShown(): void
    {
        $product = $this->getSimpleProduct();
        $this->createPremium($product['ordernumber']);
        // Main variant reference points nowhere: the product cannot be loaded
        $this->connection->update('s_articles', ['active' => 0, 'main_detail_id' => 0], ['id' => $product['id']]);

        static::assertSame([], $this->marketing->sGetPremiums());
    }

    public function testPremiumWithDeletedProductIsNotShown(): void
    {
        $this->createPremium('NUEVO5-PREMIUM-DELETED');

        static::assertSame([], $this->marketing->sGetPremiums());
    }

    public function testInactivePremiumBlockedForTheCustomerGroupIsNotShown(): void
    {
        $product = $this->getSimpleProduct();
        $this->createPremium($product['ordernumber']);
        $this->connection->update('s_articles', ['active' => 0], ['id' => $product['id']]);
        $customerGroupId = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext()
            ->getCurrentCustomerGroup()->getId();
        $this->connection->insert('s_articles_avoid_customergroups', [
            'articleID' => $product['id'],
            'customergroupID' => $customerGroupId,
        ]);

        static::assertSame([], $this->marketing->sGetPremiums());
    }

    /**
     * Active product without variants, with cover image, price and stock, assigned to the shop's category.
     *
     * @return array{id: int, ordernumber: string}
     */
    private function getSimpleProduct(): array
    {
        $product = $this->connection->fetchAssociative(
            "SELECT product.id, variant.ordernumber
            FROM s_articles product
            INNER JOIN s_articles_details variant ON variant.id = product.main_detail_id
            WHERE product.active = 1 AND variant.active = 1
                AND product.configurator_set_id IS NULL
                AND variant.instock > 0
                AND EXISTS (SELECT 1 FROM s_articles_img image WHERE image.articleID = product.id AND image.main = 1)
                AND EXISTS (SELECT 1 FROM s_articles_prices price WHERE price.articledetailsID = variant.id AND price.pricegroup = 'EK')
                AND EXISTS (SELECT 1 FROM s_articles_categories_ro category WHERE category.articleID = product.id AND category.categoryID = :category)
                AND NOT EXISTS (SELECT 1 FROM s_articles_avoid_customergroups blocked WHERE blocked.articleID = product.id)
                AND NOT EXISTS (SELECT 1 FROM s_articles_esd esd WHERE esd.articleID = product.id)
            ORDER BY product.id
            LIMIT 1",
            ['category' => $this->getShopCategoryId()]
        );
        static::assertIsArray($product);
        static::assertIsArray(
            $this->getContainer()->get('modules')->Articles()->sGetPromotionById('fix', 0, $product['id']),
            'precondition: the store front loads the active product'
        );

        return ['id' => (int) $product['id'], 'ordernumber' => (string) $product['ordernumber']];
    }

    /**
     * Active product with more than one variant.
     *
     * @return array{id: int, ordernumber: string}
     */
    private function getVariantProduct(): array
    {
        $product = $this->connection->fetchAssociative(
            'SELECT product.id, variant.ordernumber
            FROM s_articles product
            INNER JOIN s_articles_details variant ON variant.id = product.main_detail_id
            WHERE product.active = 1 AND variant.active = 1
                AND product.configurator_set_id IS NOT NULL
                AND (SELECT COUNT(*) FROM s_articles_details other WHERE other.articleID = product.id AND other.kind != 3) > 1
                AND NOT EXISTS (SELECT 1 FROM s_articles_avoid_customergroups blocked WHERE blocked.articleID = product.id)
                AND NOT EXISTS (SELECT 1 FROM s_articles_esd esd WHERE esd.articleID = product.id)
            ORDER BY product.id
            LIMIT 1'
        );
        static::assertIsArray($product);

        return ['id' => (int) $product['id'], 'ordernumber' => (string) $product['ordernumber']];
    }

    private function createPremium(string $orderNumber, float $startPrice = 0.0, int $shopId = 0): void
    {
        $this->connection->insert('s_addon_premiums', [
            'startprice' => $startPrice,
            'ordernumber' => $orderNumber,
            'ordernumber_export' => $orderNumber,
            'subshopID' => $shopId,
        ]);
    }

    /**
     * A customer with another currency than the shop: 1 of the shop = 2 of the customer.
     */
    private function useForeignCurrency(): void
    {
        $context = $this->getContainer()->get(ContextServiceInterface::class);
        $shopContext = $context->getShopContext();
        $this->connection->executeStatement('UPDATE s_core_currencies SET factor = 1.5 WHERE id = (SELECT currency_id FROM s_core_shops WHERE id = ?)', [$shopContext->getShop()->getId()]);
        $currency = clone $shopContext->getCurrency();
        $currency->setFactor(3.0);
        $foreign = new ShopContext(
            $shopContext->getBaseUrl(),
            $shopContext->getShop(),
            $currency,
            $shopContext->getCurrentCustomerGroup(),
            $shopContext->getFallbackCustomerGroup(),
            $shopContext->getTaxRules(),
            $shopContext->getPriceGroups(),
            $shopContext->getArea(),
            $shopContext->getCountry(),
            $shopContext->getState()
        );
        $service = static::createStub(ContextServiceInterface::class);
        $service->method('getShopContext')->willReturn($foreign);
        $service->method('getContext')->willReturn($foreign);
        foreach ([sMarketing::class => $this->marketing, sBasket::class => $this->basket] as $class => $module) {
            $property = new ReflectionProperty($class, 'contextService');
            $this->contextServices[] = [$property, $module, $property->getValue($module)];
            $property->setValue($module, $service);
        }
    }

    private function addProductToBasket(string $orderNumber, float $price): void
    {
        $this->connection->insert('s_order_basket', [
            'sessionID' => (string) $this->session->get('sessionId'),
            'ordernumber' => $orderNumber,
            'articleID' => 0,
            'articlename' => 'test',
            'price' => $price,
            'netprice' => $price,
            'quantity' => 1,
            'modus' => 0,
        ]);
    }

    private function addPremiumToBasket(string $orderNumber): void
    {
        $request = $this->getContainer()->get('front')->Request();
        static::assertInstanceOf(Enlight_Controller_Request_RequestHttp::class, $request);

        // sInsertPremium() ignores a repeated number within one process (static cache): reset it first
        $request->setQuery('sAddPremium', 'NUEVO5-PREMIUM-RESET');
        static::assertFalse($this->basket->sInsertPremium());

        $request->setQuery('sAddPremium', $orderNumber);
        static::assertGreaterThan(0, $this->basket->sInsertPremium());
    }

    private function countPremiumPositions(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_basket WHERE sessionID = ? AND modus = 1', [$this->session->get('sessionId')]);
    }

    private function countInShopCategory(int $productId): int
    {
        $context = $this->getContainer()->get(ContextServiceInterface::class)->getShopContext();
        $criteria = new Criteria();
        $criteria->addBaseCondition(new CategoryCondition([$this->getShopCategoryId()]));
        $criteria->addCondition(new ProductIdCondition([$productId]));

        return $this->getContainer()->get(ProductNumberSearchInterface::class)->search($criteria, $context)->getTotalCount();
    }

    private function getShopCategoryId(): int
    {
        return $this->getContainer()->get(ContextServiceInterface::class)->getShopContext()->getShop()->getCategory()->getId();
    }
}
