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

namespace Shopware\Tests\Functional\Components\Voucher;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use Nuevo5\AdminApi\Order\CancelledOrders;
use Nuevo5\Components\Voucher\OrderVoucherTypes;
use Nuevo5\Components\Voucher\VoucherType;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Order\Detail;
use Shopware\Models\Order\DetailStatus;
use Shopware\Models\Order\Order;
use Shopware\Tests\Functional\Components\CheckoutTest;
use Shopware_Models_Document_Order;

/**
 * The type of a voucher is stored with the position of the order, whatever happens to the voucher later.
 */
#[Group('Basket')]
class OrderVoucherTypesTest extends CheckoutTest
{
    public bool $clearBasketOnReset = false;

    private Connection $connection;

    public function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->prepareOrders();
    }

    protected function tearDown(): void
    {
        $this->resetOrders();
        parent::tearDown();
    }

    #[TestWith([true, 'discount'])]
    #[TestWith([false, 'discount'])]
    #[TestWith([true, null])]
    #[TestWith([false, null])]
    public function testCheckoutStoresTheType(bool $individual, ?string $type): void
    {
        $this->fillCart($individual, $type);
        $order = $this->finishOrder();
        static::assertSame([0 => null, 2 => $type], $this->types((int) $order['id']));

        // Changed and deleted later
        $this->connection->executeStatement('UPDATE s_emarketing_vouchers SET voucher_type = ?', [$type === null ? 'discount' : null]);
        static::assertSame([0 => null, 2 => $type], $this->types((int) $order['id']));
        $this->connection->executeStatement('DELETE FROM s_emarketing_vouchers');
        $this->connection->executeStatement('DELETE FROM s_emarketing_voucher_codes');
        $document = new Shopware_Models_Document_Order((int) $order['id'], ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => true]);
        $types = [];
        foreach ($document->documentContent(false)->positions as $position) {
            $types[$position->kind] = $position->voucherType;
        }
        static::assertSame(['product' => null, 'discount' => $type, 'shipping' => null], $types);
    }

    public function testEveryShareOfADividedDiscount(): void
    {
        $this->setConfig('proportionalTaxCalculation', true);
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(50.0, 7.0));
        $this->fillCart(false, 'discount', 'auto');
        $order = $this->finishOrder();
        static::assertSame(
            [['discount', '7'], ['discount', '19']],
            array_map(static fn (array $row): array => [$row[0], (string) (float) $row[1]], $this->connection->fetchAllNumeric('SELECT voucher_type, tax_rate FROM s_order_details WHERE orderID = ? AND modus = 2 ORDER BY tax_rate', [$order['id']]))
        );
    }

    /**
     * The cancelled order has it already; converting it does not ask the voucher again.
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testCancelledAndConvertedOrder(bool $individual): void
    {
        $this->fillCart($individual, 'discount');
        $id = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_order WHERE status = -1');
        static::assertSame([0 => null, 2 => 'discount'], $this->types($id));

        $this->connection->executeStatement('UPDATE s_emarketing_vouchers SET voucher_type = NULL');
        $number = $this->getContainer()->get(CancelledOrders::class)->convert($id, false);
        static::assertSame($number, $this->connection->fetchOne('SELECT ordernumber FROM s_order WHERE id = ?', [$id]));
        static::assertSame([0 => null, 2 => 'discount'], $this->types($id));
    }

    /**
     * A plugin with an INSERT of its own, as it was before the column existed.
     */
    public function testStatementOfAPlugin(): void
    {
        $this->fillCart(false, 'discount');
        $replaced = 0;
        // Removes all listeners, so the order is not finished with finishOrder()
        $this->reset();
        $this->Request()->setMethod('POST');
        $this->Request()->setParam('sAGB', 'on');
        $listener = new Enlight_Event_Handler_Default('Shopware_Modules_Order_SaveOrder_FilterDetailsSQL', function (Enlight_Event_EventArgs $args) use (&$replaced): string {
            ++$replaced;
            $row = $args->get('row');
            $order = $args->get('order');

            return sprintf(
                "INSERT INTO s_order_details (orderID, ordernumber, articleID, articleordernumber, price, quantity, name, modus, config, tax_rate, taxID) VALUES (%d, %s, %d, %s, %F, %d, 'Plugin', %d, '', %F, %d)",
                $order['id'],
                $this->connection->quote((string) $order['number']),
                $row['articleID'],
                $this->connection->quote((string) $row['ordernumber']),
                $row['priceNumeric'],
                $row['quantity'],
                $row['modus'],
                $row['tax_rate'],
                $row['taxID']
            );
        });
        $events = $this->getContainer()->get('events');
        $events->registerListener($listener);
        try {
            $this->dispatch('/checkout/finish');
        } finally {
            $events->removeListener($listener);
        }
        $id = (int) $this->connection->fetchOne('SELECT id FROM s_order WHERE ordernumber = ?', [$this->View()->getAssign('sOrderNumber')]);
        static::assertSame(2, $replaced);
        static::assertSame(['Plugin'], $this->connection->fetchFirstColumn('SELECT DISTINCT name FROM s_order_details WHERE orderID = ?', [$id]));
        static::assertSame([0 => null, 2 => 'discount'], $this->types($id));
    }

    /**
     * Backend, REST API and plugins save through the model. A position that exists keeps its type.
     */
    public function testModel(): void
    {
        $this->fillCart(false, null);
        $code = (string) $this->connection->fetchOne('SELECT ordernumber FROM s_order_basket WHERE modus = 2');
        $id = (int) $this->finishOrder()['id'];
        $this->connection->update('s_emarketing_vouchers', ['voucher_type' => 'discount'], ['ordercode' => $code]);

        $models = $this->getContainer()->get(ModelManager::class);
        $models->clear();
        $order = $models->find(Order::class, $id);
        static::assertInstanceOf(Order::class, $order);
        foreach ($order->getDetails() as $position) {
            static::assertInstanceOf(Detail::class, $position);
            $position->setPrice($position->getPrice() / 2);
        }
        foreach ([2, 0] as $mode) {
            $position = new Detail();
            // As the classic backend: known to Doctrine before it has its values
            $models->persist($position);
            $status = $models->find(DetailStatus::class, 0);
            static::assertInstanceOf(DetailStatus::class, $status);
            $position->fromArray(['number' => $order->getNumber(), 'articleId' => 0, 'articleNumber' => $code, 'articleName' => 'Neu', 'price' => -1.0, 'quantity' => 1, 'taxRate' => 0.0, 'mode' => $mode]);
            $position->setStatus($status);
            $position->setOrder($order);
        }
        $models->flush();
        $models->clear();

        static::assertSame([null, null, 'discount', null], $this->connection->fetchFirstColumn('SELECT voucher_type FROM s_order_details WHERE orderID = ? ORDER BY id', [$id]));
    }

    /**
     * ID of an individual code and ID of a voucher may be the same number; databases of Shopware 5 can have two vouchers
     * with the same order number.
     */
    public function testFind(): void
    {
        $insert = function (int $mode, ?string $type): int {
            $this->connection->insert('s_emarketing_vouchers', ['description' => 'n5', 'vouchercode' => 'n5' . $mode . $type, 'ordercode' => 'N5-DOUBLE', 'modus' => $mode, 'value' => 5, 'voucher_type' => $type]);

            return (int) $this->connection->lastInsertId();
        };
        $this->visitCart();
        $general = $insert(0, null);
        $individual = $insert(1, 'discount');
        $this->connection->executeStatement('DELETE FROM s_emarketing_voucher_codes');
        $code = $individual + 100;
        $this->connection->insert('s_emarketing_voucher_codes', ['id' => $code, 'voucherID' => $individual, 'code' => 'n5-code', 'cashed' => 0]);
        $types = $this->getContainer()->get(OrderVoucherTypes::class);

        static::assertNull($types->find($general, 'N5-DOUBLE'));
        static::assertSame(VoucherType::Discount, $types->find($code, 'N5-DOUBLE'));
        static::assertNull($types->find($general, 'N5-UNKNOWN'));
        static::assertNull($types->find($general, ''));
        $this->connection->update('s_emarketing_vouchers', ['voucher_type' => 'later-type'], ['id' => $individual]);
        static::assertNull($types->find($code, 'N5-DOUBLE'));
    }

    private function fillCart(bool $individual, ?string $type, string $tax = '0'): void
    {
        $this->loginFrontendCustomer();
        $this->addProduct($this->createProduct(50.0, 19.0));
        $number = $code = $this->createVoucher(20.0, 0, false);
        $this->connection->update('s_emarketing_vouchers', ['voucher_type' => $type, 'taxconfig' => $tax], ['ordercode' => $number]);
        if ($individual) {
            $code = 'n5' . $number;
            $this->connection->update('s_emarketing_vouchers', ['modus' => 1, 'vouchercode' => ''], ['ordercode' => $number]);
            $id = (int) $this->connection->fetchOne('SELECT id FROM s_emarketing_vouchers WHERE ordercode = ?', [$number]);
            $this->connection->insert('s_emarketing_voucher_codes', ['voucherID' => $id, 'code' => $code, 'cashed' => 0]);
        }
        static::assertTrue($this->getContainer()->get('modules')->Basket()->sAddVoucher($code));
        $this->visitConfirm();
    }

    /**
     * @return array<int, string|null> by kind of position
     */
    private function types(int $orderId): array
    {
        $types = [];
        foreach ($this->connection->fetchAllNumeric('SELECT modus, voucher_type FROM s_order_details WHERE orderID = ? ORDER BY modus', [$orderId]) as [$mode, $type]) {
            $types[(int) $mode] = $type === null ? null : (string) $type;
        }

        return $types;
    }
}
