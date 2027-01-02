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
use Nuevo5\Math\Cents;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use sBasket;
use Shopware\Tests\Functional\Components\CheckoutTest;

/**
 * No cart and no order below zero: a voucher that is worth more than the products, alone or together with discounts, leaves
 * the cart with a message. Other discounts take off the value of the products at most.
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
        $this->setConfig('proportionalTaxCalculation', false);
        $this->getContainer()->get('modules')->Admin()->logout();
        $this->getContainer()->get('session')->offsetUnset('taxFree');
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
     * 93.46 net with 7 % are 100.00, a voucher of 93.46 net with 19 % is 111.22. Without tax both are the same.
     */
    public function testNetPricesAreComparedWithTaxUnlessTheOrderIsTaxFree(): void
    {
        foreach ([false, true] as $taxFree) {
            $this->connection->executeStatement('UPDATE s_core_countries SET taxfree = ?', [(int) $taxFree]);
            $this->getContainer()->get('session')->offsetUnset('sBasketVoucherRemovedInCart');
            $this->loginFrontendCustomer('H');
            $this->connection->executeStatement('DELETE FROM s_order_basket');
            $this->addProduct($this->createProduct(100.0, 7.0), 1);
            $this->addVoucher(93.46, 'default');
            $this->visitConfirm();

            static::assertSame([0 => 93.46] + ($taxFree ? [2 => -93.46] : []), array_map(Cents::round(...), $this->prices()));
            static::assertSame($taxFree ? null : sBasket::VOUCHER_ABOVE_CART_VALUE, $this->View()->getAssign('sBasketVoucherRemovedInCart'));
            $order = $this->finish();
            static::assertSame(Cents::round(($taxFree ? 0.0 : 100.0) + (float) $order['invoice_shipping']), (float) $order['invoice_amount']);
        }
    }

    /**
     * 5.00 are less than the products, but not together with a voucher of 9.93.
     */
    public function testVoucherAndDiscountAreAboveTheValueTogether(): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(14.18, 19.0), 1);
        $this->setPaymentSurcharge(-5.0);
        $this->addVoucher(9.93);
        $this->visitConfirm();

        static::assertSame([0 => 14.18, 4 => -5.0], $this->prices());
        $this->assertReasonIsShown();
    }

    /**
     * The customer pays the shipping costs only, also if percentages are calculated from the rest.
     */
    #[DataProvider('customerGroups')]
    public function testDiscountsTakeOffTheValueOfTheProductsAtMost(string $group): void
    {
        foreach ([false, true] as $proportional) {
            $this->setConfig('proportionalTaxCalculation', $proportional);
            $this->loginFrontendCustomer($group);
            $this->connection->executeStatement('DELETE FROM s_order_basket');
            $this->addProduct($this->createProduct(14.18, 19.0), 1);
            $this->addProduct($this->createProduct(20.0, 7.0), 1);
            $this->setPaymentSurcharge(-50.0, -10.0);
            $this->addCustomerGroupDiscount($group, 1, 5.0);
            $this->visitConfirm();

            static::assertSame('confirm', $this->Request()->getActionName());
            $sum = fn (int $mode): float => (float) $this->connection->fetchOne('SELECT SUM(ROUND(price, 2)) FROM s_order_basket WHERE modus = ?', [$mode]);
            static::assertSame($group === 'EK' ? 34.18 : 30.61, $sum(0));
            static::assertSame(0.0, $sum(3));
            static::assertEqualsWithDelta(-$sum(0), $sum(4), $group === 'EK' ? 0.001 : 2.0, 'less with a higher tax rate than the products');
            $order = $this->finish();
            static::assertGreaterThan(0.0, (float) $order['invoice_shipping']);
            static::assertEqualsWithDelta((float) $order['invoice_shipping'], (float) $order['invoice_amount'], 0.011);
            static::assertGreaterThanOrEqual(0.0, Cents::round((float) $order['invoice_amount'] - (float) $order['invoice_shipping']));
        }
    }

    /**
     * With free shipping the discount becomes negative shipping costs.
     */
    #[DataProvider('customerGroups')]
    public function testDiscountInTheShippingCostsTakesOffTheValueOfTheProductsAtMost(string $group): void
    {
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET surcharge_calculation = 0, shippingfree = 1');
        foreach ([[-50.0, 0.0], [-5.0, 9.18]] as [$discount, $amount]) {
            $this->loginFrontendCustomer($group);
            $this->connection->executeStatement('DELETE FROM s_order_basket');
            $this->addProduct($this->createProduct(14.18, 19.0), 1);
            $this->setPaymentSurcharge($discount);
            $this->visitConfirm();

            static::assertSame($amount, (float) $this->finish()['invoice_amount']);
        }
    }

    /**
     * Payment plugins pass on the cart they have got.
     */
    public function testAnOrderBelowZeroIsNotSaved(): void
    {
        $this->visitCart();
        $order = $this->getContainer()->get('modules')->Order();
        $order->sComment = '';
        $order->sBasketData = ['AmountNumeric' => 5.0, 'AmountNetNumeric' => -5.0, 'AmountWithTaxNumeric' => -5.95, 'sAmountWithTax' => -5.95];
        foreach ([false, true] as $taxFree) {
            $order->sNet = $taxFree;
            try {
                $order->sSaveOrder();
                static::fail('saved');
            } catch (RuntimeException $exception) {
                static::assertStringContainsString('below zero', $exception->getMessage());
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function finish(): array
    {
        $this->visitFinish();
        $number = $this->View()->getAssign('sOrderNumber');
        static::assertNotEmpty($number);
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber = ?', [$number]);
        static::assertIsArray($order);

        return $order;
    }

    private function assertReasonIsShown(): void
    {
        $page = $this->Response()->getBody();
        static::assertIsString($page);
        static::assertStringContainsString('Gutschein und Rabatte sind zusammen höher als der Warenwert', $page);
    }

    private function addVoucher(float $value, string $tax = '0'): void
    {
        $code = $this->createVoucher($value, 0, false);
        $this->setVoucherTax($code, $tax);
        static::assertTrue($this->getContainer()->get('modules')->Basket()->sAddVoucher($code));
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
