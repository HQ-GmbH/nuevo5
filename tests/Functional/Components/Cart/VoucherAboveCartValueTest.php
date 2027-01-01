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

namespace Shopware\Tests\Functional\Components\Cart;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use sBasket;
use Shopware\Tests\Functional\Components\CheckoutTest;

/**
 * A voucher that is worth more than the products leaves the cart with a message. The cart stays usable.
 */
#[Group('Basket')]
class VoucherAboveCartValueTest extends CheckoutTest
{
    public bool $clearBasketOnReset = false;

    private Connection $connection;

    public function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM s_order_basket');
        $this->connection->insert('s_core_tax', ['tax' => '0', 'description' => '0 %']);
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET active = 0 WHERE id = 12');
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET surcharge_calculation = 3');
        $payment = (int) $this->connection->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'prepayment'");
        $this->connection->update('s_core_paymentmeans', ['active' => 1], ['id' => $payment]);
        $this->connection->executeStatement('UPDATE s_user SET paymentID = ?', [$payment]);
        $this->connection->executeStatement('INSERT IGNORE INTO s_premium_dispatch_paymentmeans (dispatchID, paymentID) SELECT id, ? FROM s_premium_dispatch', [$payment]);
        $this->setCustomerGroupSurcharge(0.0, 0.0);
        $this->setPaymentSurcharge(0.0);
        $this->clearCustomerGroupDiscount('EK');
        $this->clearCustomerGroupDiscount('H');
    }

    protected function tearDown(): void
    {
        $this->_view?->clearAssign();
        $this->getContainer()->get('session')->offsetUnset('sBasketVoucherRemovedInCart');
        $this->getContainer()->get('modules')->Admin()->logout();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function customerGroups(): array
    {
        return ['gross prices' => ['EK'], 'net prices' => ['H']];
    }

    /**
     * The payment method takes off 10 % of the products: of 14.18, not of an amount below zero.
     */
    #[DataProvider('customerGroups')]
    public function testVoucherIsRemovedOnTheConfirmPage(string $group): void
    {
        $this->loginFrontendCustomer($group);
        $this->addProduct($this->createProduct(14.18, 0.0), 1);
        $this->setPaymentSurcharge(0.0, -10.0);
        $this->addVoucher(20.0);
        $this->visitConfirm();

        static::assertSame('confirm', $this->Request()->getActionName());
        static::assertSame([0 => 14.18, 4 => -1.42], $this->prices());
        static::assertSame(sBasket::VOUCHER_ABOVE_CART_VALUE, $this->View()->getAssign('sBasketVoucherRemovedInCart'));
        $this->assertReasonIsShown();

        $this->visitFinish();
        static::assertNotEmpty($this->View()->getAssign('sOrderNumber'));
    }

    public function testCartShowsTheProductsAndTheReason(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0), 1);
        $this->addVoucher(20.0);
        foreach (['/checkout/cart', '/checkout/ajaxCart'] as $page) {
            $this->reset();
            $this->dispatch($page);
            static::assertSame([0 => 14.18], $this->prices(), $page);
            $this->assertReasonIsShown();
        }
    }

    public function testVoucherUpToTheValueStays(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0), 1);
        $this->addVoucher(14.18);
        $this->visitConfirm();

        static::assertSame([0 => 14.18, 2 => -14.18], $this->prices());
        static::assertNull($this->View()->getAssign('sBasketVoucherRemovedInCart'));
    }

    /**
     * A new voucher that fits replaces the message about the former one.
     */
    public function testMessageDisappearsWithAnotherVoucher(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0), 1);
        $this->addVoucher(20.0);
        $this->visitCart();
        $this->reset();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['sVoucher' => $this->createVoucher(5.0, 0, false), 'sTargetAction' => 'cart']);
        $this->dispatch('/checkout/addVoucher');

        static::assertSame([0 => 14.18, 2 => -5.0], $this->prices());
        static::assertFalse($this->getContainer()->get('session')->offsetExists('sBasketVoucherRemovedInCart'));
    }

    /**
     * A discount of the payment method above the value of the products: back to the cart, without an error.
     */
    public function testAmountBelowZeroWithoutAVoucher(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0), 1);
        $this->setPaymentSurcharge(-50.0);
        $this->visitConfirm();

        static::assertSame('cart', $this->Request()->getActionName());
    }

    private function assertReasonIsShown(): void
    {
        $page = $this->Response()->getBody();
        static::assertIsString($page);
        static::assertStringContainsString('Gutschein ist mehr wert als die Artikel', $page);
    }

    private function addVoucher(float $value): void
    {
        static::assertTrue($this->getContainer()->get('modules')->Basket()->sAddVoucher($this->createVoucher($value, 0, false)));
    }

    /**
     * @return array<int, float> by kind of position
     */
    private function prices(): array
    {
        $content = $this->View()->getAssign('sBasket')['content'] ?? [];

        return array_map(floatval(...), array_column($content, 'priceNumeric', 'modus'));
    }
}
