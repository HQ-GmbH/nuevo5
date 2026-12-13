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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Plugin_TestCase;
use Enlight_Controller_Request_RequestHttp;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_Controller_Response_ResponseTestCase;
use Enlight_Template_Manager;
use Enlight_View_Default;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Random;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shopware_Controllers_Frontend_Checkout::addPremiumAction()
 */
class CheckoutPremiumTest extends Enlight_Components_Test_Plugin_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        parent::setUp();

        $this->getContainer()->get('session')->offsetSet('sessionId', Random::getAlphanumericString(32));
        $this->getContainer()->get('session')->offsetUnset('sErrorMessages');
        // Only the premiums of this test (rolled back after each test)
        $this->connection->executeStatement('DELETE FROM s_addon_premiums');
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get('session')->offsetUnset('sErrorMessages');
        $this->getContainer()->get('session')->offsetSet('sessionId', null);
        $this->getContainer()->get('front')->setRequest(new Enlight_Controller_Request_RequestHttp());

        parent::tearDown();
    }

    public function testWithoutSelectionAndWithoutVariantsNoVariantIsRequested(): void
    {
        $product = $this->getProduct(false);
        $this->createPremium($product['ordernumber']);
        $this->connection->update('s_articles', ['active' => 0], ['id' => $product['id']]);

        $this->dispatchAddPremium('');

        static::assertSame(
            $this->getSnippet('CheckoutPremiumNotAdded'),
            $this->getContainer()->get('session')->get('sErrorMessages')
        );
        static::assertNotSame(
            $this->getSnippet('CheckoutSelectPremiumVariant'),
            $this->getContainer()->get('session')->get('sErrorMessages')
        );
    }

    public function testWithoutSelectionAndWithVariantsAVariantIsRequested(): void
    {
        $product = $this->getProduct(true);
        $this->createPremium($product['ordernumber']);

        $this->dispatchAddPremium('');

        static::assertSame(
            $this->getSnippet('CheckoutSelectPremiumVariant'),
            $this->getContainer()->get('session')->get('sErrorMessages')
        );
    }

    public function testInactivePremiumProductIsAddedToTheBasket(): void
    {
        $product = $this->getProduct(false);
        $this->createPremium($product['ordernumber']);
        $this->connection->update('s_articles', ['active' => 0], ['id' => $product['id']]);

        // sBasket::sInsertPremium() ignores a repeated number within one process (static cache): reset it first
        $this->dispatchAddPremium('NUEVO5-PREMIUM-RESET');
        $this->dispatchAddPremium($product['ordernumber']);

        static::assertNull($this->getContainer()->get('session')->get('sErrorMessages'));
        static::assertSame(
            $product['ordernumber'],
            $this->connection->fetchOne(
                'SELECT ordernumber FROM s_order_basket WHERE sessionID = ? AND modus = 1',
                [$this->getContainer()->get('session')->get('sessionId')]
            )
        );
    }

    private function dispatchAddPremium(string $orderNumber): void
    {
        $controller = $this->getContainer()->get('shopware_controllers_frontend_checkout');
        $controller->setView(new Enlight_View_Default(new Enlight_Template_Manager()));

        $request = new Enlight_Controller_Request_RequestTestCase();
        $response = new Enlight_Controller_Response_ResponseTestCase();
        $front = $this->getContainer()->get('front');
        $front->setRequest($request);
        $front->setResponse($response);

        $request->setMethod(Request::METHOD_POST);
        $request->setPost(['sAddPremium' => $orderNumber]);

        $controller->setContainer($this->getContainer());
        $controller->setFront($front);
        $controller->setRequest($request);
        $controller->setResponse($response);
        $controller->init();
        $controller->addPremiumAction();

        static::assertTrue($response->isRedirect());
    }

    /**
     * Active product (with or without more than one variant) that the store front shows in the shop.
     *
     * @return array{id: int, ordernumber: string}
     */
    private function getProduct(bool $withVariants): array
    {
        $variantCondition = $withVariants
            ? 'product.configurator_set_id IS NOT NULL
                AND (SELECT COUNT(*) FROM s_articles_details other WHERE other.articleID = product.id AND other.kind != 3) > 1'
            : 'product.configurator_set_id IS NULL';

        $product = $this->connection->fetchAssociative(
            'SELECT product.id, variant.ordernumber
            FROM s_articles product
            INNER JOIN s_articles_details variant ON variant.id = product.main_detail_id
            WHERE product.active = 1 AND variant.active = 1
                AND ' . $variantCondition . '
                AND EXISTS (SELECT 1 FROM s_articles_prices price WHERE price.articledetailsID = variant.id AND price.pricegroup = \'EK\')
                AND EXISTS (SELECT 1 FROM s_articles_categories_ro category WHERE category.articleID = product.id AND category.categoryID = :category)
                AND NOT EXISTS (SELECT 1 FROM s_articles_avoid_customergroups blocked WHERE blocked.articleID = product.id)
                AND NOT EXISTS (SELECT 1 FROM s_articles_esd esd WHERE esd.articleID = product.id)
            ORDER BY product.id
            LIMIT 1',
            [
                'category' => $this->getContainer()->get(ContextServiceInterface::class)->getShopContext()
                    ->getShop()->getCategory()->getId(),
            ]
        );
        static::assertIsArray($product);

        return ['id' => (int) $product['id'], 'ordernumber' => (string) $product['ordernumber']];
    }

    private function createPremium(string $orderNumber): void
    {
        $this->connection->insert('s_addon_premiums', [
            'startprice' => 0,
            'ordernumber' => $orderNumber,
            'ordernumber_export' => $orderNumber,
            'subshopID' => 0,
        ]);
    }

    private function getSnippet(string $name): string
    {
        return (string) $this->getContainer()->get('snippets')->getNamespace('frontend')->get($name);
    }
}
