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

namespace Shopware\Tests\Functional\Components\Order;

use Nuevo5\Math\Cents;
use PHPUnit\Framework\Attributes\Group;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Shopware\Bundle\OrderBundle\Service\CalculationServiceInterface;
use Shopware\Components\Cart\ConditionalLineItemServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Order\Order;
use Shopware\Tests\Functional\AdminApi\AdminApiRequestTrait;
use Shopware\Tests\Functional\Components\CheckoutTest;
use Shopware_Controllers_Frontend_Payment;
use Shopware_Models_Document_Order;

/**
 * One amount from the cart to the invoice: what the customer pays, the order and its invoice are the same to the cent,
 * with vouchers, discounts and surcharges in percent or a foreign currency, and saving the order in the backend without
 * a change leaves it as it is.
 */
#[Group('Basket')]
class CentAmountsTest extends CheckoutTest
{
    use AdminApiRequestTrait;

    /**
     * Purchases with random values, the same ones in every run. More of them for a thorough check.
     */
    private const PURCHASES = 24;

    private const TOTALS = ['invoice_amount', 'invoice_amount_net', 'invoice_shipping', 'invoice_shipping_net', 'invoice_shipping_tax_rate', 'is_proportional_calculation'];

    private const SIMPLE = [
        'taxFree' => false, 'currency' => 'EUR', 'perPiece' => false, 'proportional' => false, 'automaticTax' => true, 'voucherTax' => 'default',
        'discount' => 0.0, 'surcharge' => 0.0, 'paymentPercent' => 0.0, 'shipping' => 4.9, 'dispatchPosition' => 1, 'priceGroup' => 0.0,
    ];

    public bool $clearBasketOnReset = false;

    private float $paid = 0.0;

    public function setUp(): void
    {
        parent::setUp();
        $this->connection->executeStatement('DELETE FROM s_order_basket');
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET active = 0 WHERE id = 12');
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET shippingfree = NULL, tax_calculation = 0');
        foreach (['20', '0'] as $taxRate) {
            $this->connection->insert('s_core_tax', ['tax' => $taxRate, 'description' => $taxRate . ' %']);
        }
        $payment = (int) $this->connection->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'prepayment'");
        $this->connection->update('s_core_paymentmeans', ['active' => 1], ['id' => $payment]);
        $this->connection->executeStatement('UPDATE s_user SET paymentID = ?', [$payment]);
        $this->connection->executeStatement('INSERT IGNORE INTO s_premium_dispatch_paymentmeans (dispatchID, paymentID) SELECT id, ? FROM s_premium_dispatch', [$payment]);
    }

    protected function tearDown(): void
    {
        $this->_view?->clearAssign();
        foreach (['proportionalTaxCalculation' => false, 'roundNetAfterTax' => false, 'taxautomode' => true] as $name => $value) {
            $this->setConfig($name, $value);
        }
        $this->getContainer()->reset('shopware.cart.net_rounding');
        $this->getContainer()->reset(CalculationServiceInterface::class);
        $this->getContainer()->get('modules')->Admin()->logout();
        $this->getContainer()->get('session')->offsetUnset('taxFree');
        $this->getContainer()->get(ModelManager::class)->clear();
        parent::tearDown();
    }

    public function testPaymentOrderAndInvoiceAreTheSame(): void
    {
        $differences = [];
        foreach (range(1, self::PURCHASES) as $number) {
            $random = new Randomizer(new Mt19937($number));
            $purchase = [
                'group' => ['EK', 'H'][$number % 2],
                'taxFree' => $number % 8 > 5,
                'currency' => $number % 3 === 0 ? 'USD' : 'EUR',
                'perPiece' => $random->getInt(0, 1) === 1,
                'proportional' => $random->getInt(0, 2) === 0,
                'automaticTax' => $random->getInt(0, 2) > 0,
                'voucherTax' => ['auto', 'default', '1', '4', 'none'][$random->getInt(0, 4)],
                'voucher' => $random->getInt(0, 3) === 0 ? 0.0 : $random->getInt(100, 1999) / 100,
                'percent' => $random->getInt(0, 1) === 1,
                'discount' => $random->getInt(0, 2) === 0 ? $random->getInt(10, 99) / 10 : 0.0,
                'surcharge' => $random->getInt(0, 1) === 0 ? $random->getInt(1, 999) / 100 : 0.0,
                'paymentPercent' => $random->getInt(0, 2) === 0 ? $random->getInt(-50, 50) / 10 : 0.0,
                'shipping' => $random->getInt(0, 999) / 100,
                'dispatchPosition' => $random->getInt(0, 1),
                'products' => array_map(
                    static fn (): array => [$random->getInt(199, 9999) / 100, [19.0, 7.0, 20.0, 0.0][$random->getInt(0, 3)], $random->getInt(1, 7)],
                    range(1, $random->getInt(1, 3))
                ),
                'priceGroup' => $random->getInt(0, 1) === 0 ? $random->getInt(10, 299) / 10 : 0.0,
            ];
            $orderId = $this->purchase($purchase);
            foreach ($this->differences($orderId, $purchase['taxFree']) as $difference) {
                $differences[] = $number . ': ' . $difference . ' ' . json_encode($purchase, JSON_THROW_ON_ERROR);
            }
        }
        static::assertSame([], $differences, \count($differences) . ' differences');
    }

    /**
     * 13.7 % of 124.80 are 17.0976: stored that way, tax and invoice could differ by a cent from the payment.
     */
    public function testAPercentageIsRoundedOnce(): void
    {
        foreach (['default', '1', 'auto'] as $tax) {
            $orderId = $this->purchase(['group' => 'H', 'voucher' => 13.7, 'percent' => true, 'voucherTax' => $tax, 'products' => [[49.5, 19.0, 3]]] + self::SIMPLE);
            $voucher = array_values(array_filter($this->positions($orderId), static fn (array $position): bool => (int) $position['modus'] === 2));
            static::assertSame([-17.1], array_map(static fn (array $position): float => (float) $position['price'], $voucher), $tax);
            static::assertSame([], $this->differences($orderId, false), $tax);
        }
    }

    /**
     * 10 % off 10.01 are 9.01, net 7.5714: four pieces are 30.29 net. With 7.571 per piece they would be 30.28.
     */
    public function testAPriceGroupHasTheSameNetAmountAsTheInvoice(): void
    {
        $orderId = $this->purchase(['group' => 'EK', 'voucher' => 0.0, 'percent' => false, 'priceGroup' => 10.0, 'products' => [[10.01, 19.0, 4]]] + self::SIMPLE);
        $order = $this->row($orderId);
        static::assertSame(9.01, (float) $this->positions($orderId)[0]['price']);
        static::assertSame(30.29, Cents::round((float) $order['invoice_amount_net'] - (float) $order['invoice_shipping_net']));
        static::assertSame([], $this->differences($orderId, false));
    }

    /**
     * 3 x 1.15 are 2.875 net with 20 %, exactly half a cent: 2.88. With the stored net price of a piece it would be 2.87.
     */
    public function testHalfACentNetIsRoundedAsOnTheInvoice(): void
    {
        foreach ([[1.15, 3, 2.88], [1.15, 9, 8.63], [2.33, 3, 5.83]] as [$price, $quantity, $net]) {
            $orderId = $this->purchase(['group' => 'EK', 'voucher' => 0.0, 'percent' => false, 'products' => [[$price, 20.0, $quantity]]] + self::SIMPLE);
            $order = $this->row($orderId);
            static::assertSame($net, Cents::round((float) $order['invoice_amount_net'] - (float) $order['invoice_shipping_net']), $quantity . ' x ' . $price);
            static::assertSame([], $this->differences($orderId, false));
        }
    }

    /**
     * 3 x 88.82 net and a voucher of 266.45 net are 0.01 net, but both are 319.74 with 20 %: only the shipping costs are left.
     */
    public function testProductsAndVoucherOfTheSameValueWithTax(): void
    {
        $orderId = $this->purchase(['group' => 'H', 'voucher' => 266.45, 'percent' => false, 'voucherTax' => 'auto', 'perPiece' => true, 'products' => [[106.58, 20.0, 3]]] + self::SIMPLE);
        $order = $this->row($orderId);
        static::assertSame((float) $order['invoice_shipping'], (float) $order['invoice_amount']);
        static::assertSame(0.01, Cents::round((float) $order['invoice_amount_net'] - (float) $order['invoice_shipping_net']));
        static::assertSame([], $this->differences($orderId, false));
    }

    /**
     * Vouchers and discounts around the value of the products and above it.
     */
    public function testNoOrderIsBelowZero(): void
    {
        $differences = [];
        foreach (range(1, self::PURCHASES) as $number) {
            $random = new Randomizer(new Mt19937(1000 + $number));
            $purchase = [
                'group' => ['EK', 'H'][$number % 2],
                'taxFree' => $number % 8 > 5,
                'proportional' => $random->getInt(0, 1) === 1,
                'automaticTax' => $random->getInt(0, 1) === 1,
                'perPiece' => $random->getInt(0, 1) === 1,
                'voucherTax' => ['auto', 'default', '1', '4', 'none'][$random->getInt(0, 4)],
                'voucher' => $random->getInt(0, 1) === 0 ? 0.0 : $random->getInt(8000, 10000) / 100,
                'percent' => $random->getInt(0, 1) === 1,
                'discount' => $random->getInt(0, 1) === 0 ? $random->getInt(10, 990) / 10 : 0.0,
                'paymentDiscount' => -$random->getInt(0, 20000) / 100,
                'paymentPercent' => $random->getInt(0, 1) === 0 ? $random->getInt(-1000, 50) / 10 : 0.0,
                'shipping' => $random->getInt(0, 999) / 100,
                'freeShipping' => $random->getInt(0, 1) === 1,
                'dispatchPosition' => $random->getInt(0, 1),
                'products' => array_map(
                    static fn (): array => [$random->getInt(199, 4999) / 100, [19.0, 7.0, 20.0, 0.0][$random->getInt(0, 3)], $random->getInt(1, 3)],
                    range(1, $random->getInt(1, 3))
                ),
            ] + self::SIMPLE;
            $orderId = $this->purchase($purchase);
            $found = $this->differences($orderId, $purchase['taxFree']);
            if ((float) $this->row($orderId)['invoice_amount'] < 0.0) {
                $found[] = 'below zero';
            }
            foreach ($found as $difference) {
                $differences[] = $number . ': ' . $difference . ' ' . json_encode($purchase, JSON_THROW_ON_ERROR);
            }
        }
        static::assertSame([], $differences, \count($differences) . ' differences');
    }

    /**
     * 7.50 shipping costs (3.60 and 1.3 % of the products) are 6.30 net with 19 %. Divided with a small position of 7 %
     * they are 6.31.
     */
    public function testAPositionAddedAndRemovedAgainChangesNothing(): void
    {
        $orderId = $this->purchase(['group' => 'EK', 'voucher' => 0.0, 'percent' => false, 'proportional' => true, 'shipping' => 3.6, 'products' => [[100.0, 19.0, 3]]] + self::SIMPLE);
        $amounts = fn (): array => array_map(floatval(...), array_intersect_key($this->row($orderId), array_flip(self::TOTALS)));
        $shippingNet = fn (): float => (float) $this->row($orderId)['invoice_shipping_net'];
        $before = $amounts();
        static::assertSame(6.3, $shippingNet());
        $position = ['articleNumber' => 'n5', 'articleName' => 'n5', 'quantity' => 1, 'price' => 2.5, 'taxId' => 4];
        $added = fn (): int => (int) $this->connection->fetchOne("SELECT id FROM s_order_details WHERE orderID = ? AND articleordernumber = 'n5'", [$orderId]);

        $window = fn (): array => ['orderId' => $orderId, 'orderID' => $orderId, 'changed' => $this->row($orderId)['changed']];
        $form = ['mode' => 0, 'articleId' => 0, 'statusId' => 0, 'taxRate' => 0] + $position;
        $this->backend('savePosition', ['id' => 0] + $window() + $form);
        $this->backend('savePosition', ['id' => $added(), 'quantity' => 2] + $window() + $form);
        static::assertSame(6.31, $shippingNet());
        $this->backend('deletePosition', ['positions' => [['id' => $added()]]] + $window());
        static::assertSame($before, $amounts(), 'former backend');

        $this->signOut();
        $this->loginAsAdministrator();
        $path = '/v1/orders/' . $orderId . '/positions';
        $force = ['changed' => null, 'force' => true];
        $id = $this->call(200, 'POST', $path, $force + $position)['id'];
        $this->call(200, 'PUT', $path . '/' . $id, $force + ['quantity' => 2]);
        static::assertSame(6.31, $shippingNet());
        $this->call(200, 'POST', $path . '/delete', $force + ['ids' => [$id]]);
        static::assertSame($before, $amounts(), 'new backend');
    }

    public function testASurchargeOfTheDispatchMethodHasWholeCents(): void
    {
        $this->visitCart();
        foreach (['EK', 'H'] as $group) {
            $this->loginFrontendCustomer($group);
            $this->getContainer()->get(ConditionalLineItemServiceInterface::class)->addConditionalLineItem('Aufschlag', 'n5-' . $group, 6.8135, 19.0, 4);
            $row = $this->connection->fetchNumeric('SELECT price, netprice FROM s_order_basket WHERE ordernumber = ?', ['n5-' . $group]);
            static::assertEquals([6.81, $group === 'EK' ? 5.72 : 6.81], $row, $group);
        }
    }

    /**
     * An order from before keeps its amounts and tax rates until something really changes.
     */
    public function testAnOlderOrderStaysAsItIs(): void
    {
        $orderId = $this->purchase(['group' => 'H', 'voucher' => 13.7, 'percent' => true, 'products' => [[49.5, 19.0, 3]]] + self::SIMPLE);
        $this->connection->delete('s_nuevo5_order_shipping_taxes', ['order_id' => $orderId]);
        $this->connection->update('s_order', ['invoice_amount' => 1234.56, 'invoice_amount_net' => 1037.445, 'invoice_shipping_net' => 7.9206424112941871], ['id' => $orderId]);
        $this->connection->update('s_order_details', ['price' => -17.10339], ['orderID' => $orderId, 'modus' => 2]);
        $this->connection->update('s_order_details', ['tax_rate' => 16.0], ['orderID' => $orderId, 'modus' => 0]);
        $amounts = fn (): array => [
            array_intersect_key($this->row($orderId), array_flip(self::TOTALS)),
            array_map(static fn (array $position): array => [$position['price'], $position['quantity'], $position['tax_rate']], $this->positions($orderId)),
        ];
        $before = $amounts();

        $this->saveInFormerBackend($orderId);
        static::assertSame($before, $amounts());
        $this->saveInNewBackend($orderId);
        static::assertSame($before, $amounts());
        static::assertSame('n5-2', $this->row($orderId)['trackingcode']);

        $this->loginAsAdministrator();
        $product = (int) $this->positions($orderId)[0]['id'];
        $this->call(200, 'PUT', '/v1/orders/' . $orderId . '/positions/' . $product, ['changed' => null, 'force' => true, 'quantity' => 2]);
        $changed = $this->row($orderId);
        static::assertLessThan(200.0, (float) $changed['invoice_amount']);
        static::assertEqualsWithDelta(83.2 - 17.1 + 7.9206, (float) $changed['invoice_amount_net'], 0.0051);
    }

    /**
     * @return list<string>
     */
    private function differences(int $orderId, bool $taxFree): array
    {
        $found = [];
        $order = $this->row($orderId);
        $cents = static fn (mixed $amount): int => (int) round((float) $amount * 100);
        $compare = static function (string $name, mixed $first, mixed $second) use (&$found, $cents): void {
            if ($cents($first) !== $cents($second)) {
                $found[] = \sprintf('%s %.4f / %.4f', $name, $first, $second);
            }
        };

        $compare('payment', $this->paid, $order['invoice_amount']);
        foreach ($this->connection->fetchAllAssociative('SELECT modus, price FROM s_order_details WHERE orderID = ? AND modus <> 0', [$orderId]) as $position) {
            if (abs((float) $position['price'] - Cents::round((float) $position['price'])) > 1e-9) {
                $found[] = 'position ' . $position['modus'] . ' ' . $position['price'];
            }
        }
        $document = new Shopware_Models_Document_Order($orderId, ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => true]);
        $compare('invoice', $order['invoice_amount'], $document->__get($taxFree ? 'amountNetto' : 'amount'));
        $compare('invoice net', $order['invoice_amount_net'], $document->__get('amountNetto'));

        foreach (['service' => $this->calculate(...), 'former backend' => $this->saveInFormerBackend(...), 'new backend' => $this->saveInNewBackend(...)] as $name => $save) {
            $save($orderId);
            $after = $this->row($orderId);
            foreach (self::TOTALS as $field) {
                $compare($name . ' ' . $field, $order[$field], $after[$field]);
            }
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $purchase
     *
     * @return int ID of the order
     */
    private function purchase(array $purchase): int
    {
        foreach (['proportionalTaxCalculation' => 'proportional', 'roundNetAfterTax' => 'perPiece', 'taxautomode' => 'automaticTax'] as $name => $option) {
            $this->setConfig($name, $purchase[$option]);
        }
        $this->getContainer()->reset('shopware.cart.net_rounding');
        $this->getContainer()->reset(CalculationServiceInterface::class);
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET surcharge_calculation = ?, shippingfree = ?', [$purchase['dispatchPosition'] === 1 ? 3 : 0, ($purchase['freeShipping'] ?? false) ? 0.01 : null]);
        $this->connection->executeStatement('UPDATE s_premium_shippingcosts SET value = ?, factor = 1.3', [$purchase['shipping']]);
        $this->setPaymentSurcharge($purchase['paymentDiscount'] ?? $purchase['surcharge'], $purchase['paymentPercent']);
        $this->setCustomerGroupSurcharge($purchase['surcharge'] > 0.0 ? 100000.0 : 0.0, $purchase['surcharge'] + 0.03);
        $this->clearCustomerGroupDiscount($purchase['group']);
        if ($purchase['discount'] > 0.0) {
            $this->addCustomerGroupDiscount($purchase['group'], 1, $purchase['discount']);
        }
        $this->connection->executeStatement('UPDATE s_core_countries SET taxfree = ?', [(int) $purchase['taxFree']]);
        $currency = (int) $this->connection->fetchOne('SELECT id FROM s_core_currencies WHERE currency = ?', [$purchase['currency']]);
        $this->connection->executeStatement('UPDATE s_core_shops SET currency_id = ?', [$currency]);
        $this->connection->executeStatement('INSERT IGNORE INTO s_core_shop_currencies (shop_id, currency_id) SELECT id, ? FROM s_core_shops', [$currency]);
        $this->getContainer()->get(ModelManager::class)->clear();

        $this->connection->executeStatement('DELETE FROM s_order_basket');
        $this->getContainer()->get('session')->offsetUnset('taxFree');
        $this->loginFrontendCustomer($purchase['group']);
        foreach ($purchase['products'] as [$price, $taxRate, $quantity]) {
            $product = $this->createProduct($price, $taxRate);
            if ($purchase['priceGroup'] > 0.0) {
                $this->setPriceGroup($product, $purchase['priceGroup']);
            }
            $this->addProduct($product, $quantity);
        }
        if ($purchase['voucher'] > 0.0) {
            $code = $this->createVoucher($purchase['voucher'], 0, $purchase['percent']);
            $this->setVoucherTax($code, $purchase['voucherTax']);
            static::assertNotFalse($this->getContainer()->get('modules')->Basket()->sAddVoucher($code));
        }
        $this->visitConfirm();
        static::assertSame('confirm', $this->Request()->getActionName());
        // what a payment plugin asks for
        $payment = new class() extends Shopware_Controllers_Frontend_Payment {
            public function __construct()
            {
            }
        };
        $this->paid = (float) $payment->getAmount();
        $this->visitFinish();
        $number = (string) $this->View()->getAssign('sOrderNumber');
        static::assertNotSame('', $number);
        $this->getContainer()->get(ModelManager::class)->clear();

        return (int) $this->connection->fetchOne('SELECT id FROM s_order WHERE ordernumber = ?', [$number]);
    }

    private function setPriceGroup(string $product, float $percent): void
    {
        $this->connection->executeStatement('DELETE FROM s_core_pricegroups_discounts WHERE groupID = 1');
        $this->connection->executeStatement('INSERT INTO s_core_pricegroups_discounts (groupID, customergroupID, discount, discountstart) SELECT 1, id, ?, 1 FROM s_core_customergroups', [$percent]);
        $this->connection->executeStatement('UPDATE s_articles SET pricegroupID = 1, pricegroupActive = 1 WHERE id = (SELECT articleID FROM s_articles_details WHERE ordernumber = ?)', [$product]);
    }

    private function calculate(int $orderId): void
    {
        $models = $this->getContainer()->get(ModelManager::class);
        $order = $models->find(Order::class, $orderId);
        static::assertInstanceOf(Order::class, $order);
        $this->getContainer()->get(CalculationServiceInterface::class)->recalculateOrderTotals($order);
        $models->flush();
        $models->clear();
    }

    /**
     * The windows send every value again, rounded and as text.
     */
    private function saveInFormerBackend(int $orderId): void
    {
        $order = $this->row($orderId);
        $this->backend('save', [
            'id' => $orderId,
            'billing' => [[]],
            'shipping' => [[]],
            'invoiceShipping' => (string) round((float) $order['invoice_shipping'], 2),
            'invoiceShippingNet' => (string) round((float) $order['invoice_shipping_net'], 2),
            'invoiceShippingTaxRate' => (string) $order['invoice_shipping_tax_rate'],
            'isProportionalCalculation' => (string) $order['is_proportional_calculation'],
            'trackingCode' => 'n5-1',
            'changed' => $order['changed'],
        ]);
        foreach ($this->positions($orderId) as $position) {
            $this->backend('savePosition', [
                'id' => $position['id'],
                'orderId' => $orderId,
                'mode' => $position['modus'],
                'articleId' => $position['articleID'],
                'articleNumber' => $position['articleordernumber'],
                'articleName' => $position['name'],
                'quantity' => $position['quantity'],
                'statusId' => 1,
                'price' => (string) round((float) $position['price'], 2),
                'taxRate' => $position['tax_rate'],
                'taxId' => $position['taxID'],
                'changed' => $this->row($orderId)['changed'],
            ]);
        }
    }

    private function saveInNewBackend(int $orderId): void
    {
        $this->signOut();
        $this->loginAsAdministrator();
        $order = $this->call(200, 'GET', '/v1/orders/' . $orderId);
        $body = ['changed' => null, 'force' => true, 'trackingCode' => 'n5-2'];
        // Discounts of payment methods can be negative shipping costs, they cannot be entered
        if ($order['invoiceShipping'] >= 0) {
            $body['invoiceShipping'] = $order['invoiceShipping'];
        }
        if ($order['invoiceShipping'] >= 0 && \count($order['shippingTaxes']) < 2) {
            $body['invoiceShippingNet'] = $order['invoiceShippingNet'];
        }
        $this->call(200, 'PUT', '/v1/orders/' . $orderId, $body);
        foreach ($this->call(200, 'GET', '/v1/orders/' . $orderId . '/positions')['items'] as $position) {
            $body = ['changed' => null, 'force' => true, 'statusId' => 2, 'price' => $position['price'], 'quantity' => $position['quantity']];
            if ($position['taxId'] !== null) {
                $body['taxId'] = $position['taxId'];
            }
            $this->call(200, 'PUT', '/v1/orders/' . $orderId . '/positions/' . $position['id'], $body);
        }
        $this->signOut();
    }

    /**
     * @param array<string, mixed> $params
     */
    private function backend(string $action, array $params): void
    {
        $this->getContainer()->get(ModelManager::class)->clear();
        $this->reset();
        $auth = $this->getContainer()->get('plugins')->Backend()->Auth();
        $auth->setNoAuth();
        try {
            $this->Request()->setMethod('POST');
            $this->Request()->setPost($params);
            $this->dispatch('backend/Order/' . $action);
        } finally {
            $auth->setNoAuth(false);
        }
        $answer = $this->View()->getAssign();
        static::assertTrue($answer['success'] ?? false, $action . ': ' . ($answer['message'] ?? ''));
        $this->getContainer()->get(ModelManager::class)->clear();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $orderId): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE id = ?', [$orderId]);
        static::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function positions(int $orderId): array
    {
        return $this->connection->fetchAllAssociative('SELECT * FROM s_order_details WHERE orderID = ? ORDER BY id', [$orderId]);
    }
}
