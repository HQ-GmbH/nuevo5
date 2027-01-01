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

use ArrayObject;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use Nuevo5\Components\Datev\DatevDocumentLoader;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DocumentBookingBuilder;
use Nuevo5\Components\EInvoice\EInvoiceSettings;
use Nuevo5\Components\EInvoice\Invoice;
use Nuevo5\Components\EInvoice\InvoiceCalculator;
use Nuevo5\Components\EInvoice\InvoiceChecker;
use Nuevo5\Components\EInvoice\InvoiceLine;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;
use Nuevo5\Components\Order\ShippingTaxStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Shopware\Bundle\OrderBundle\Service\CalculationServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Order\Detail;
use Shopware\Models\Order\DetailStatus;
use Shopware\Models\Order\Order;
use Shopware\Tests\Functional\Components\CheckoutTest;
use Shopware_Models_Document_Order;

/**
 * Tax of the shipping costs from the cart to the DATEV export: cart, confirmation mail, order, document, e-invoice and
 * bookings show the same amounts, because all of them read the lines stored with the order.
 */
#[Group('Basket')]
class ShippingTaxesTest extends CheckoutTest
{
    public bool $clearBasketOnReset = false;

    private Connection $connection;

    private ShippingTaxStore $store;

    public function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->store = $this->getContainer()->get(ShippingTaxStore::class);
        $this->connection->executeStatement('DELETE FROM s_order_basket');
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET active = 0 WHERE id = 12');
        $this->setPaymentSurcharge(0);
        $this->setCustomerGroupSurcharge(0, 0);
        $payment = (int) $this->connection->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'prepayment'");
        $this->connection->update('s_core_paymentmeans', ['active' => 1], ['id' => $payment]);
        $this->connection->executeStatement('UPDATE s_user SET paymentID = ?', [$payment]);
        $this->connection->executeStatement('INSERT IGNORE INTO s_premium_dispatch_paymentmeans (dispatchID, paymentID) SELECT id, ? FROM s_premium_dispatch', [$payment]);
        $this->setConfig('proportionalTaxCalculation', true);
    }

    protected function tearDown(): void
    {
        // the next test class would otherwise find the assigned order in the view
        $this->_view?->clearAssign();
        $this->setConfig('proportionalTaxCalculation', false);
        $this->getContainer()->get('modules')->Admin()->logout();
        $this->getContainer()->get('session')->offsetUnset('taxFree');
        $this->getContainer()->get(ModelManager::class)->clear();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{list<array{0: float, 1: float, 2?: int}>, float, 2?: array<string, mixed>}>
     */
    public static function orders(): iterable
    {
        yield 'products with 7 and 19 %' => [[[50.0, 19.0], [50.0, 7.0]], 8.9];
        yield 'odd cents' => [[[33.33, 19.0], [12.35, 7.0], [7.77, 7.0]], 4.99];
        yield 'one cent' => [[[50.0, 19.0], [50.0, 7.0]], 0.01];
        yield 'three rates' => [[[19.99, 19.0], [9.95, 7.0], [3.33, 5.0]], 6.95];
        yield 'product with 0 %' => [[[33.33, 19.0], [12.35, 0.0]], 4.99];
        foreach (['EK', 'H'] as $group) {
            $products = [[17.31, 0.0, 3], [27.65, 7.0, 4]];
            yield $group . ': product with 0 %, voucher' => [$products, 4.53, ['group' => $group, 'voucher' => 95.36]];
            yield $group . ': product with 0 %, surcharges' => [$products, 4.53, ['group' => $group, 'surcharge' => 5.01]];
            yield $group . ': product with 0 %, voucher and surcharges' => [[[29.74, 7.0], [5.12, 0.0, 2], [33.33, 19.0]], 4.53, ['group' => $group, 'voucher' => 13.99, 'surcharge' => 5.01]];
            yield $group . ': only 0 %, voucher and surcharges' => [[[12.35, 0.0, 2]], 4.53, ['group' => $group, 'voucher' => 5.01, 'surcharge' => 5.01]];
            yield $group . ': only 0 %, voucher and surcharges without the setting' => [[[12.35, 0.0, 2]], 4.53, ['group' => $group, 'voucher' => 5.01, 'surcharge' => 5.01, 'off' => true]];
            yield $group . ': several pieces' => [[[14.7441, 19.0, 6]], 4.53, ['group' => $group]];
        }
        yield 'only products with 0 %' => [[[12.35, 0.0]], 4.99];
        yield 'one rate' => [[[19.99, 7.0]], 4.9];
        yield 'free shipping' => [[[50.0, 19.0], [50.0, 7.0]], 0.0];
        yield 'net prices' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['group' => 'H']];
        yield 'tax-free' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['taxFree' => true]];
        yield 'foreign currency' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['currency' => 'USD']];
        yield 'fixed tax of the dispatch method' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['fixed' => 19.0]];
        yield 'voucher in all tax rates' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['voucher' => 5.01]];
        yield 'voucher with net prices' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['group' => 'H', 'voucher' => 5.01]];
        yield 'surcharges' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['surcharge' => 5.01]];
        yield 'surcharges with net prices' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['group' => 'H', 'surcharge' => 5.01]];
        yield 'voucher and surcharges in foreign currency' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['currency' => 'USD', 'voucher' => 5.01, 'surcharge' => 5.01]];
        yield 'without the setting' => [[[33.33, 19.0], [12.35, 7.0]], 4.99, ['off' => true]];
    }

    /**
     * @param list<array{0: float, 1: float, 2?: int}> $products price, tax rate and quantity
     * @param array<string, mixed>                     $options
     */
    #[DataProvider('orders')]
    public function testEverythingShowsTheSameAmounts(array $products, float $shipping, array $options = []): void
    {
        [$orderId, $basket, $mail] = $this->order($products, $shipping, $options);
        $order = $this->row($orderId);
        $taxes = $this->store->load($orderId);
        static::assertNotNull($taxes, 'every new order has lines');
        $taxFree = isset($options['taxFree']);

        // Order
        static::assertSame((int) $taxFree, (int) $order['taxfree']);
        static::assertSame($options['currency'] ?? 'EUR', $order['currency']);
        static::assertEqualsWithDelta($taxes->gross(), (float) $order['invoice_shipping'], 0.0001);
        static::assertEqualsWithDelta($taxes->net(), (float) $order['invoice_shipping_net'], 0.0001);
        $rates = array_values(array_unique(array_column($products, 1)));
        sort($rates);
        $divided = \count($rates) > 1 && !$taxFree && !isset($options['fixed']) && !isset($options['off']);
        static::assertSame($divided, (int) $order['is_proportional_calculation'] === 1);
        static::assertSame($divided ? $rates : [match (true) {
            $taxFree => 0.0,
            isset($options['fixed']) => 19.0,
            default => (float) end($rates),
        }], array_column($taxes->lines(), 'taxRate'));
        static::assertSame(!isset($options['fixed']) && !isset($options['off']), $taxes->followsProducts);

        // Cart and confirmation mail
        static::assertEqualsWithDelta($taxes->net(), $basket['sShippingcostsNet'], 0.0001);
        if (!$taxFree) {
            static::assertEqualsWithDelta($taxes->gross(), $basket['sShippingcostsWithTax'], 0.0001);
            static::assertEquals(self::cents($basket['sTaxRates']), self::cents($mail['sTaxRates']));
        }
        static::assertEqualsWithDelta((float) $order['invoice_amount_net'], (float) $mail['sAmountNetNumeric'], 0.0001);

        // Document
        $document = new Shopware_Models_Document_Order($orderId, ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => true]);
        $positions = self::rows($document->__get('positions'));
        $shippingPositions = array_values(array_filter($positions, static fn (array $position): bool => !isset($position['id'])));
        $shares = array_values(array_filter($taxes->lines(), static fn (array $line): bool => $line['gross'] !== 0.0));
        static::assertSame(
            array_map(static fn (array $line): array => [$line['taxRate'], $line['gross'], $line['net']], $shares),
            array_map(static fn (array $position): array => [$position['tax'], $position['amount'], $position['amount_netto']], $shippingPositions)
        );
        if (!$taxFree) {
            static::assertEqualsWithDelta((float) $order['invoice_amount'], $document->__get('amount'), 0.0051);
        }
        static::assertEqualsWithDelta((float) $order['invoice_amount_net'], $document->__get('amountNetto'), 0.0051);
        if (!$taxFree) {
            static::assertEquals(self::cents($basket['sTaxRates']), self::cents((array) $document->__get('tax')));
        }

        // E-invoice, with shipping costs as positions and without
        $settings = new EInvoiceSettings(format: Invoice::FORMAT_EN16931, sellerName: 'Beispiel Handel GmbH', sellerCountry: 'DE', sellerVatId: 'DE123456789');
        $mapper = new OrderInvoiceMapper();
        $withoutShipping = new Shopware_Models_Document_Order($orderId, ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => false]);
        foreach ([[$document, true], [$withoutShipping, false]] as [$source, $included]) {
            $invoice = $mapper->map(
                (array) $source->__get('order'),
                self::rows($source->__get('positions')),
                (array) $source->__get('billing'),
                (array) $source->__get('shipping'),
                (array) $source->__get('user'),
                ['typeKey' => 'invoice', 'number' => '1', 'date' => '2027-01-01', 'shippingIncluded' => $included],
                $settings
            );
            $lines = array_values(array_filter($invoice->lines, static fn (InvoiceLine $line): bool => str_starts_with($line->name, 'Versandkosten')));
            static::assertSame(
                array_map(static fn (array $line): array => [$line['taxRate'], (int) round($line['net'] * 100)], $shares),
                array_map(static fn (InvoiceLine $line): array => [$line->taxRate, $line->netAmountCents], $lines)
            );
            static::assertSame((int) round((float) $order['invoice_amount'] * 100), $invoice->expectedPayableCents);
            static::assertLessThanOrEqual(\count($rates), abs((new InvoiceCalculator())->calculate($invoice)->roundingCents));
            if (!$taxFree && !isset($options['currency'])) {
                static::assertSame([], (new InvoiceChecker())->check($invoice));
            }
        }

        // DATEV
        $this->connection->insert('s_order_documents', [
            'date' => '2027-01-01', 'type' => (int) $this->connection->fetchOne("SELECT id FROM s_core_documents WHERE `key` = 'invoice'"),
            'userID' => (int) $order['userID'], 'orderID' => $orderId, 'amount' => (float) $order['invoice_amount'], 'docID' => '900001', 'hash' => '',
        ]);
        $documentId = (int) $this->connection->lastInsertId();
        $loaded = $this->getContainer()->get(DatevDocumentLoader::class)->load([$documentId])['documents'][$documentId];
        static::assertSame(
            array_map(static fn (array $line): array => [$line['taxRate'], $line['net']], $shares),
            array_values(array_map(
                static fn (array $position): array => [$position['tax'], $position['amount_netto']],
                array_filter($loaded->positions, static fn (array $position): bool => $position['shipping'])
            ))
        );
        if (!isset($options['currency']) && !$taxFree && !\in_array(5.0, $rates, true)) {
            $datev = (new DatevSettings(active: true, consultantNumber: '1234567', clientNumber: '10001', collectiveDebtor: '10000'))->withChart('SKR03', true);
            $result = (new DocumentBookingBuilder())->build($loaded, $datev, $settings, []);
            static::assertSame([], $result->errors);
            $sum = 0;
            foreach ($result->bookings as $booking) {
                $sum += ($booking->debitCredit === 'S' ? 1 : -1) * $booking->amountCents;
            }
            static::assertSame((int) round((float) $order['invoice_amount'] * 100), $sum);
        }
    }

    /**
     * 6 x 12.39 net: the cart rounds the tax of every piece, and the customer pays that amount.
     */
    public function testNetPricesAreRoundedPerPieceEverywhere(): void
    {
        $this->setConfig('roundNetAfterTax', true);
        $this->getContainer()->reset('shopware.cart.net_rounding');
        [$orderId, $basket] = $this->order([[14.7441, 19.0, 6]], 4.53, ['group' => 'H']);
        static::assertEqualsWithDelta(92.97, (float) $basket['sAmountWithTax'], 0.0001);
        static::assertEqualsWithDelta(92.97, (float) $this->row($orderId)['invoice_amount'], 0.0001);
        $document = new Shopware_Models_Document_Order($orderId, ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => true]);
        static::assertEqualsWithDelta(92.97, $document->__get('amount'), 0.0001);
        static::assertEqualsWithDelta(78.15, $document->__get('amountNetto'), 0.0001);
    }

    /**
     * The tax rule of a country can differ from the tax of the product: a change of the order keeps the stored rate.
     */
    public function testAChangedOrderKeepsItsRates(): void
    {
        foreach ([0.0, 7.0] as $rate) {
            [$orderId] = $this->order([[50.0, 19.0]], 0.0, ['group' => 'H']);
            $this->connection->update('s_order_details', ['tax_rate' => $rate], ['orderID' => $orderId]);
            $this->change($orderId, static function (Order $order): void {
                $order->setInternalComment('x');
            });
            $order = $this->row($orderId);
            static::assertEqualsWithDelta(42.02, (float) $order['invoice_amount_net'], 0.0001);
            static::assertEqualsWithDelta(round(42.02 * (1 + $rate / 100), 2), (float) $order['invoice_amount'], 0.0001);

            // An order from before: the rate may be missing
            $this->connection->delete('s_nuevo5_order_shipping_taxes', ['order_id' => $orderId]);
            $this->change($orderId, static function (Order $order): void {
                $order->setInternalComment('y');
            });
            static::assertEqualsWithDelta(50.0, (float) $this->row($orderId)['invoice_amount'], 0.0001);
        }
    }

    public function testNumbersOfAMixedOrder(): void
    {
        [$orderId] = $this->order([[50.0, 19.0], [50.0, 7.0]], 8.9);

        static::assertSame([
            ['taxRate' => 7.0, 'gross' => 4.45, 'net' => 4.16, 'tax' => 0.29],
            ['taxRate' => 19.0, 'gross' => 4.45, 'net' => 3.74, 'tax' => 0.71],
        ], $this->store->load($orderId)?->lines());
        $order = $this->row($orderId);
        static::assertEqualsWithDelta(108.9, (float) $order['invoice_amount'], 0.0001);
        static::assertEqualsWithDelta(7.9, (float) $order['invoice_shipping_net'], 0.0001);
    }

    /**
     * Voucher, surcharge of the payment method and surcharge for small orders follow the same rule; with net prices the
     * amount is net.
     */
    public function testVoucherAndSurchargesAreDividedTheSameWay(): void
    {
        foreach (['EK' => [[50.0, 19.0], [50.0, 7.0]], 'H' => [[59.5, 19.0], [53.5, 7.0]]] as $group => $products) {
            [$orderId] = $this->order($products, 8.9, ['group' => $group, 'voucher' => 10.0, 'surcharge' => 10.0]);
            $positions = $this->connection->fetchAllAssociative('SELECT modus, tax_rate, price FROM s_order_details WHERE orderID = ? AND modus <> 0 ORDER BY modus, id', [$orderId]);
            static::assertCount(6, $positions, $group);
            foreach ($positions as $position) {
                static::assertEqualsWithDelta((int) $position['modus'] === 2 ? -5.0 : 5.0, (float) $position['price'], 0.0001, $group . ' ' . $position['tax_rate']);
            }
        }
    }

    public function testVoucherIsStoredInWholeCents(): void
    {
        [$orderId] = $this->order([[33.33, 19.0], [12.35, 7.0]], 4.99, ['voucher' => 5.01]);

        $prices = array_map(floatval(...), $this->connection->fetchFirstColumn('SELECT price FROM s_order_details WHERE orderID = ? AND modus = 2 ORDER BY tax_rate', [$orderId]));
        static::assertCount(2, $prices);
        static::assertEqualsWithDelta(-5.01, array_sum($prices), 0.00001);
        foreach ($prices as $price) {
            static::assertEqualsWithDelta(round($price, 2), $price, 0.00001);
        }
    }

    public function testChangedOrderIsCalculatedOnce(): void
    {
        [$orderId] = $this->order([[50.0, 19.0], [50.0, 7.0]], 8.9);
        $models = $this->getContainer()->get(ModelManager::class);

        // other shipping costs
        $this->change($orderId, static function (Order $order): void {
            $order->setInvoiceShipping(4.99);
        });
        $taxes = $this->store->load($orderId);
        static::assertSame([4.99, true], [$taxes?->gross(), $taxes?->isDivided()]);
        $order = $this->row($orderId);
        static::assertEqualsWithDelta((float) $taxes?->net(), (float) $order['invoice_shipping_net'], 0.0001);
        static::assertEqualsWithDelta(104.99, (float) $order['invoice_amount'], 0.0001);
        static::assertEqualsWithDelta(round(50 / 1.19, 2) + round(50 / 1.07, 2) + (float) $taxes?->net(), (float) $order['invoice_amount_net'], 0.0001);

        // the product with 7 % is removed: one rate is left
        $this->change($orderId, static function (Order $order) use ($models): void {
            foreach ($order->getDetails()->toArray() as $detail) {
                if ((float) $detail->getTaxRate() === 7.0) {
                    $order->getDetails()->removeElement($detail);
                    $models->remove($detail);
                }
            }
        });
        static::assertSame([['taxRate' => 19.0, 'gross' => 4.99, 'net' => 4.19, 'tax' => 0.8]], $this->store->load($orderId)?->lines());
        $order = $this->row($orderId);
        static::assertSame([0, 19.0], [(int) $order['is_proportional_calculation'], (float) $order['invoice_shipping_tax_rate']]);
        static::assertEqualsWithDelta(54.99, (float) $order['invoice_amount'], 0.0001);
        static::assertEqualsWithDelta(round(50 / 1.19, 2) + 4.19, (float) $order['invoice_amount_net'], 0.0001);

        // and one with 7 % comes back
        $this->addPosition($orderId, 50.0, 7.0);
        static::assertSame([7.0, 19.0], array_column($this->store->load($orderId)?->lines() ?? [], 'taxRate'));
        static::assertSame(1, (int) $this->row($orderId)['is_proportional_calculation']);

        // only the comment changes: nothing else does
        $before = [$this->row($orderId), $this->store->load($orderId)];
        $this->change($orderId, static function (Order $order): void {
            $order->setInternalComment('x');
        });
        static::assertEquals($before[1], $this->store->load($orderId));
        static::assertSame($before[0]['invoice_amount_net'], $this->row($orderId)['invoice_amount_net']);

        $models->remove($models->find(Order::class, $orderId) ?? throw new RuntimeException('Order not found'));
        $models->flush();
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_order_shipping_taxes WHERE order_id = ?', [$orderId]));
    }

    /**
     * The cart counts products with 0 %, so a later change has to do the same.
     */
    public function testProductsWithoutTaxCountAfterAChange(): void
    {
        [$orderId] = $this->order([[50.0, 19.0], [50.0, 0.0]], 10.0);
        $expected = $this->store->load($orderId)?->lines();
        static::assertSame([0.0, 19.0], array_column($expected ?? [], 'taxRate'));

        foreach ([5.0, 10.0] as $shipping) {
            $this->change($orderId, static function (Order $order) use ($shipping): void {
                $order->setInvoiceShipping($shipping);
            });
        }
        static::assertSame($expected, $this->store->load($orderId)?->lines());
        $this->store->rebuild($orderId, true);
        static::assertSame($expected, $this->store->load($orderId)?->lines());
    }

    public function testChosenRateIsKept(): void
    {
        [$orderId] = $this->order([[50.0, 19.0]], 4.9);
        $this->change($orderId, static function (Order $order): void {
            $order->setInvoiceShippingTaxRate(7.0);
        });
        static::assertSame([['taxRate' => 7.0, 'gross' => 4.9, 'net' => 4.58, 'tax' => 0.32]], $this->store->load($orderId)?->lines());
        static::assertEqualsWithDelta(4.58, (float) $this->row($orderId)['invoice_shipping_net'], 0.0001);

        $this->addPosition($orderId, 50.0, 7.0);
        static::assertSame([7.0], array_column($this->store->load($orderId)?->lines() ?? [], 'taxRate'));
        static::assertSame(0, (int) $this->row($orderId)['is_proportional_calculation']);

        // only the net amount is entered
        $this->change($orderId, static function (Order $order): void {
            $order->setInvoiceShippingNet(10.0);
        });
        static::assertSame([['taxRate' => 7.0, 'gross' => 10.7, 'net' => 10.0, 'tax' => 0.7]], $this->store->load($orderId)?->lines());
        static::assertEqualsWithDelta(110.7, (float) $this->row($orderId)['invoice_amount'], 0.0001);
    }

    /**
     * @return iterable<string, array{?float, ?float}>
     */
    public static function taxFreeChanges(): iterable
    {
        yield 'gross and net' => [10.0, 10.0];
        yield 'only gross' => [10.0, null];
        yield 'only net' => [null, 10.0];
    }

    #[DataProvider('taxFreeChanges')]
    public function testChangedShippingCostsOfATaxFreeOrder(?float $gross, ?float $net): void
    {
        [$orderId] = $this->order([[50.0, 19.0]], 4.99, ['taxFree' => true]);
        $this->change($orderId, static function (Order $order) use ($gross, $net): void {
            $order->setInvoiceShipping($gross ?? $order->getInvoiceShipping());
            $order->setInvoiceShippingNet($net ?? $order->getInvoiceShippingNet());
        });

        static::assertSame([['taxRate' => 0.0, 'gross' => 10.0, 'net' => 10.0, 'tax' => 0.0]], $this->store->load($orderId)?->lines());
        $order = $this->row($orderId);
        $products = (float) $this->connection->fetchOne('SELECT SUM(ROUND(price, 2) * quantity) FROM s_order_details WHERE orderID = ?', [$orderId]);
        foreach (['invoice_shipping' => 10.0, 'invoice_shipping_net' => 10.0, 'invoice_amount' => $products + 10.0, 'invoice_amount_net' => $products + 10.0] as $field => $expected) {
            static::assertEqualsWithDelta($expected, (float) $order[$field], 0.0001, $field);
        }
    }

    public function testCreditWithAnotherRateGivesNoNegativeShare(): void
    {
        [$orderId] = $this->order([[50.0, 7.0]], 4.99);
        $expected = $this->store->load($orderId)?->lines();

        $this->addPosition($orderId, -10.0, 19.0);

        static::assertSame([['taxRate' => 7.0, 'gross' => 4.99, 'net' => 4.66, 'tax' => 0.33]], $expected);
        static::assertSame($expected, $this->store->load($orderId)?->lines());
        $order = $this->row($orderId);
        static::assertSame([0, 7.0], [(int) $order['is_proportional_calculation'], (float) $order['invoice_shipping_tax_rate']]);
        static::assertEqualsWithDelta(44.99, (float) $order['invoice_amount'], 0.0001);
    }

    /**
     * The window of the Ext JS backend sends the tax of the shipping costs as it was before the positions changed.
     */
    public function testFormerValuesOfTheOrderWindowAreNoChoice(): void
    {
        [$orderId] = $this->order([[50.0, 19.0]], 8.9);
        $opened = $this->window($orderId);
        static::assertSame([false, 19.0, 7.48], [$opened['isProportionalCalculation'], $opened['invoiceShippingTaxRate'], $opened['invoiceShippingNet']]);

        // answer for the window when a position is saved
        $answer = $this->backend('savePosition', [
            'id' => 0, 'orderId' => $orderId, 'mode' => 0, 'articleId' => 0, 'articleNumber' => 'n5-position', 'articleName' => 'Position',
            'quantity' => 1, 'statusId' => 0, 'price' => 50.0, 'taxRate' => 7.0, 'changed' => $this->row($orderId)['changed'],
            'taxId' => (int) $this->connection->fetchOne('SELECT id FROM s_core_tax WHERE tax = 7 ORDER BY id LIMIT 1'),
        ]);
        $divided = $this->store->load($orderId);
        static::assertSame([4.45, 4.45], array_column($divided?->lines() ?? [], 'gross'));
        static::assertSame([8.9, 7.9, 0.0, true], [$answer['invoiceShipping'], $answer['invoiceShippingNet'], $answer['invoiceShippingTaxRate'], $answer['isProportionalCalculation']]);
        $before = $this->row($orderId);
        static::assertEqualsWithDelta(108.9, (float) $before['invoice_amount'], 0.0001);

        // only the tracking code is new, everything else is from before
        $this->backend('save', ['trackingCode' => 'n5-1', 'changed' => $before['changed']] + $opened);
        $after = $this->row($orderId);
        static::assertSame('n5-1', $after['trackingcode']);
        static::assertEquals($divided, $this->store->load($orderId));
        foreach (['invoice_amount', 'invoice_amount_net', 'invoice_shipping', 'invoice_shipping_net', 'invoice_shipping_tax_rate', 'is_proportional_calculation'] as $field) {
            static::assertEqualsWithDelta((float) $before[$field], (float) $after[$field], 0.0001, $field);
        }

        // and back to one rate, the window still has the division
        $opened = $this->window($orderId);
        $this->change($orderId, static function (Order $order): void {
            foreach ($order->getDetails() as $detail) {
                $detail->setTaxRate(19.0);
            }
        });
        $this->backend('save', ['trackingCode' => 'n5-2', 'changed' => $this->row($orderId)['changed']] + $opened);
        static::assertSame([['taxRate' => 19.0, 'gross' => 8.9, 'net' => 7.48, 'tax' => 1.42]], $this->store->load($orderId)?->lines());

        // with current values the rate can still be chosen
        $this->backend('save', ['invoiceShippingTaxRate' => 7.0, 'changed' => $this->row($orderId)['changed']] + $this->window($orderId));
        static::assertSame([7.0], array_map(floatval(...), $this->connection->fetchFirstColumn('SELECT tax_rate FROM s_nuevo5_order_shipping_taxes WHERE order_id = ?', [$orderId])));
    }

    public function testUnknownRateIsNotSavedAsZero(): void
    {
        [$orderId] = $this->order([[50.0, 19.0]], 8.9);
        $this->connection->update('s_order', ['invoice_shipping_tax_rate' => null], ['id' => $orderId]);

        $this->backend('save', ['trackingCode' => 'n5-1', 'changed' => $this->row($orderId)['changed']] + $this->window($orderId));

        static::assertSame('n5-1', $this->row($orderId)['trackingcode']);
        static::assertSame([['taxRate' => 19.0, 'gross' => 8.9, 'net' => 7.48, 'tax' => 1.42]], $this->store->load($orderId)?->lines());
    }

    public function testOrderFromBeforeStaysAsItIs(): void
    {
        [$orderId] = $this->order([[50.0, 19.0], [50.0, 7.0]], 8.9);
        $this->connection->delete('s_nuevo5_order_shipping_taxes', ['order_id' => $orderId]);
        $this->connection->update('s_order', ['invoice_shipping_net' => 7.9206424112941871], ['id' => $orderId]);

        $document = new Shopware_Models_Document_Order($orderId, ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => true]);
        $shipping = array_values(array_filter(self::rows($document->__get('positions')), static fn (array $position): bool => !isset($position['id'])));
        static::assertCount(2, $shipping);
        static::assertEqualsWithDelta(7.9206, array_sum(array_column($shipping, 'amount_netto')), 0.0005);
        static::assertNotSame(round($shipping[0]['amount_netto'], 2), $shipping[0]['amount_netto'], 'former calculation, not rounded');

        $this->change($orderId, static function (Order $order): void {
            $order->setInvoiceShipping(10.0);
        });
        static::assertNull($this->store->load($orderId));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_order_shipping_taxes WHERE order_id = ?', [$orderId]));
        static::assertEqualsWithDelta(7.9206, (float) $this->row($orderId)['invoice_shipping_net'], 0.0001);
    }

    public function testLinesNoLongerCountAfterADirectChange(): void
    {
        [$orderId] = $this->order([[50.0, 19.0], [50.0, 7.0]], 8.9);
        $this->connection->update('s_order', ['invoice_shipping' => 5.0], ['id' => $orderId]);

        static::assertNull($this->store->load($orderId));
        $document = new Shopware_Models_Document_Order($orderId, ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => true]);
        $shipping = array_values(array_filter(self::rows($document->__get('positions')), static fn (array $position): bool => !isset($position['id'])));
        static::assertEqualsWithDelta([2.5, 2.5], array_column($shipping, 'amount'), 0.001, 'an order of today, not the former calculation');
    }

    /**
     * A plugin changes the shipping costs while the order is saved.
     */
    public function testChangedParametersOfAPlugin(): void
    {
        [$orderId] = $this->order([[50.0, 19.0], [50.0, 7.0]], 8.9, ['filter' => static function (Enlight_Event_EventArgs $args): array {
            return ['invoice_shipping' => 5.0, 'invoice_shipping_net' => 4.45] + $args->getReturn();
        }]);

        $taxes = $this->store->load($orderId);
        static::assertSame([5.0, true], [$taxes?->gross(), $taxes?->isDivided()]);
    }

    /**
     * @param list<array{0: float, 1: float, 2?: int}> $products price, tax rate and quantity
     * @param array<string, mixed>                     $options
     *
     * @return array{int, array<string, mixed>, array<string, mixed>} ID of the order, cart and context of the mail
     */
    private function order(array $products, float $shipping, array $options = []): array
    {
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET surcharge_calculation = 3, shippingfree = NULL, tax_calculation = 0');
        $this->connection->executeStatement('UPDATE s_premium_shippingcosts SET value = ?, factor = 0', [$shipping]);
        $this->setConfig('proportionalTaxCalculation', !isset($options['off']));
        if (isset($options['fixed'])) {
            $this->connection->executeStatement('UPDATE s_premium_dispatch SET tax_calculation = (SELECT id FROM s_core_tax WHERE tax = ? ORDER BY id LIMIT 1)', [$options['fixed']]);
        }
        $this->setPaymentSurcharge($options['surcharge'] ?? 0.0);
        $this->setCustomerGroupSurcharge(isset($options['surcharge']) ? 1000.0 : 0.0, $options['surcharge'] ?? 0.0);
        if (isset($options['taxFree'])) {
            $this->connection->executeStatement('UPDATE s_core_countries SET taxfree = 1');
        }
        if (isset($options['currency'])) {
            $currency = (int) $this->connection->fetchOne('SELECT id FROM s_core_currencies WHERE currency = ?', [$options['currency']]);
            $this->connection->executeStatement('UPDATE s_core_shops SET currency_id = ?', [$currency]);
            $this->connection->executeStatement('INSERT IGNORE INTO s_core_shop_currencies (shop_id, currency_id) SELECT id, ? FROM s_core_shops', [$currency]);
            $this->getContainer()->get(ModelManager::class)->clear();
        }
        $this->loginFrontendCustomer($options['group'] ?? 'EK');
        foreach ($products as $product) {
            [$price, $taxRate] = $product;
            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_tax WHERE tax = ?', [$taxRate]) === 0) {
                $this->connection->insert('s_core_tax', ['tax' => number_format($taxRate, 2, '.', ''), 'description' => $taxRate . ' %']);
            }
            $this->addProduct($this->createProduct($price, $taxRate), $product[2] ?? 1);
        }
        if (isset($options['voucher'])) {
            $code = $this->createVoucher($options['voucher'], 0, false);
            $this->setVoucherTax($code, 'auto');
            $this->getContainer()->get('modules')->Basket()->sAddVoucher($code);
        }
        $this->visitConfirm();
        static::assertSame('confirm', $this->Request()->getActionName());
        $basket = $this->View()->getAssign('sBasketProportional');
        // kept with the order that becomes a cancelled one if the customer stops here
        $temporary = (int) $this->connection->fetchOne("SELECT id FROM s_order WHERE ordernumber = '0' AND status = -1 ORDER BY id DESC LIMIT 1");
        static::assertEqualsWithDelta($basket['sShippingcostsNet'], $this->store->load($temporary)?->net(), 0.0001);

        $mail = [];
        $listeners = [new Enlight_Event_Handler_Default('Shopware_Modules_Order_SendMail_FilterContext', static function (Enlight_Event_EventArgs $args) use (&$mail): array {
            return $mail = $args->getReturn();
        })];
        if (isset($options['filter'])) {
            $listeners[] = new Enlight_Event_Handler_Default('Shopware_Modules_Order_SaveOrder_FilterParams', $options['filter']);
        }
        $this->reset();
        $this->Request()->setMethod('POST');
        $this->Request()->setParam('sAGB', 'on');
        foreach ($listeners as $listener) {
            $this->getContainer()->get('events')->registerListener($listener);
        }
        try {
            $this->dispatch('/checkout/finish');
        } finally {
            foreach ($listeners as $listener) {
                $this->getContainer()->get('events')->removeListener($listener);
            }
        }
        $number = (string) $this->View()->getAssign('sOrderNumber');
        static::assertNotSame('', $number);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_order_shipping_taxes WHERE order_id = ?', [$temporary]));
        $this->getContainer()->get(ModelManager::class)->clear();

        return [(int) $this->connection->fetchOne('SELECT id FROM s_order WHERE ordernumber = ?', [$number]), $basket, $mail];
    }

    /**
     * As both backends: change, new totals, save.
     *
     * @param callable(Order): void $change
     */
    private function change(int $orderId, callable $change): void
    {
        $models = $this->getContainer()->get(ModelManager::class);
        $order = $models->find(Order::class, $orderId);
        static::assertInstanceOf(Order::class, $order);
        $change($order);
        $this->getContainer()->get(CalculationServiceInterface::class)->recalculateOrderTotals($order);
        $models->flush();
        $models->clear();
    }

    /**
     * Shipping costs as the order window of the Ext JS backend has them; an unknown rate is 0 there.
     *
     * @return array<string, mixed>
     */
    private function window(int $orderId): array
    {
        $order = $this->row($orderId);

        return [
            'id' => $orderId,
            'billing' => [[]],
            'shipping' => [[]],
            'invoiceShipping' => (float) $order['invoice_shipping'],
            'invoiceShippingNet' => (float) $order['invoice_shipping_net'],
            'invoiceShippingTaxRate' => (float) $order['invoice_shipping_tax_rate'],
            'isProportionalCalculation' => (int) $order['is_proportional_calculation'] === 1,
        ];
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed> answer of the Ext JS backend
     */
    private function backend(string $action, array $params): array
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
        static::assertTrue($answer['success'] ?? false, (string) ($answer['message'] ?? ''));
        $this->getContainer()->get(ModelManager::class)->clear();

        return $answer;
    }

    private function addPosition(int $orderId, float $price, float $taxRate): void
    {
        $models = $this->getContainer()->get(ModelManager::class);
        $this->change($orderId, static function (Order $order) use ($models, $price, $taxRate): void {
            $source = $order->getDetails()->first();
            static::assertInstanceOf(Detail::class, $source);
            $position = new Detail();
            $position->fromArray([
                'number' => $order->getNumber(), 'articleId' => $source->getArticleId(), 'articleNumber' => 'n5-position', 'articleName' => 'Position',
                'price' => $price, 'quantity' => 1, 'taxRate' => $taxRate, 'mode' => 0, 'shipped' => 0, 'shippedGroup' => 0, 'esdArticle' => 0, 'config' => '',
            ]);
            $position->setStatus($models->find(DetailStatus::class, 0) ?? throw new RuntimeException('Status not found'));
            $position->setOrder($order);
            $order->getDetails()->add($position);
            $models->persist($position);
        });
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
    private static function rows(mixed $positions): array
    {
        return array_values(array_map(
            static fn (mixed $position): array => $position instanceof ArrayObject ? $position->getArrayCopy() : (array) $position,
            (array) $positions
        ));
    }

    /**
     * Tax per rate in cents, without rates whose tax is 0.
     *
     * @param array<int|string, float> $rates
     *
     * @return array<string, int>
     */
    private static function cents(array $rates): array
    {
        $cents = [];
        foreach ($rates as $rate => $tax) {
            $value = (int) round((float) $tax * 100);
            if ($value !== 0) {
                $cents[number_format((float) $rate, 2)] = $value;
            }
        }
        ksort($cents);

        return $cents;
    }
}
