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

namespace Shopware\Tests\Functional\PluginSdk;

use Closure;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Nuevo5\PluginSdk\Event\ChangeOriginKind;
use Nuevo5\PluginSdk\Order\OrderStatusUpdate;
use Nuevo5\PluginSdk\Order\OrderStatusWriter;
use Nuevo5\PluginSdk\Order\StatusMail;
use Nuevo5\PluginSdk\Order\UnknownOrderException;
use Nuevo5\PluginSdk\Order\UnknownOrderStatusException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Models\Order\Order;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Status of an order changed by plugins; with a second connection and the mail: {@see ParallelWritesTest}.
 */
class OrderStatusWriterTest extends TestCase
{
    use ChangeListenerTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->id = (int) $this->connection->fetchOne("SELECT id FROM s_order WHERE ordernumber = '20001'");
        $this->connection->update('s_order', ['status' => 0, 'cleared' => 17, 'trackingcode' => '', 'changed' => '2026-01-01 10:00:00'], ['id' => $this->id]);
        $this->connection->delete('s_order_history', ['orderID' => $this->id]);
        $this->getContainer()->get('models')->clear();
    }

    public function testChangesBothStatuses(): void
    {
        $stock = $this->connection->fetchFirstColumn('SELECT instock FROM s_articles_details ORDER BY id');
        $this->listen();
        $result = $this->writer()->change('AcmeShipping', $this->id, new OrderStatusUpdate(7, 12, "Sent\nby parcel", 'JD0001'));
        static::assertTrue($result->changed());
        static::assertNotNull($result->status);
        static::assertSame([0, 7, 17, 12], [$result->status->orderFrom, $result->status->orderTo, $result->status->paymentFrom, $result->status->paymentTo]);
        static::assertSame([7, 12, true, StatusMail::None], [$result->orderStatusId, $result->paymentStatusId, $result->trackingCodeChanged, $result->mail]);

        $row = $this->connection->fetchAssociative('SELECT status, cleared, trackingcode, changed FROM s_order WHERE id = ?', [$this->id]);
        static::assertIsArray($row);
        static::assertSame([7, 12, 'JD0001'], [(int) $row['status'], (int) $row['cleared'], $row['trackingcode']]);
        // The backend notices that the order was changed
        static::assertNotSame('2026-01-01 10:00:00', $row['changed']);
        static::assertSame([[0, 7, 17, 12, "Sent\nby parcel"]], $this->history());
        static::assertSame($stock, $this->connection->fetchFirstColumn('SELECT instock FROM s_articles_details ORDER BY id'));

        $changes = $this->changes();
        static::assertCount(1, $changes);
        static::assertSame([ChangeOriginKind::Plugin, 'AcmeShipping'], [$changes[0]->origin->kind, $changes[0]->origin->name]);
        static::assertEqualsCanonicalizing(['orderStatus', 'paymentStatus', 'trackingCode'], $changes[0]->fields);
        static::assertEquals($result->status, $changes[0]->status);
    }

    public function testTheSameStatusAgain(): void
    {
        $update = new OrderStatusUpdate(orderStatusId: 1, comment: 'first', trackingCode: 'A', sendMail: true);
        static::assertSame(StatusMail::AfterCommit, $this->writer()->change('AcmeShipping', $this->id, $update)->mail);
        $this->connection->update('s_order', ['changed' => '2026-01-01 10:00:00'], ['id' => $this->id]);
        $this->listen();
        $result = $this->writer()->change('AcmeShipping', $this->id, $update);
        static::assertSame([false, null, StatusMail::None], [$result->changed(), $result->status, $result->mail]);
        static::assertSame([1, 17], [$result->orderStatusId, $result->paymentStatusId]);
        static::assertSame('2026-01-01 10:00:00', $this->connection->fetchOne('SELECT changed FROM s_order WHERE id = ?', [$this->id]));
        static::assertSame([], $this->heard());

        // Only the tracking number is new
        $result = $this->writer()->change('AcmeShipping', $this->id, new OrderStatusUpdate(orderStatusId: 1, comment: 'second', trackingCode: 'B', sendMail: true));
        static::assertSame([true, null, true, StatusMail::None], [$result->changed(), $result->status, $result->trackingCodeChanged, $result->mail]);
        static::assertSame(['order updated ' . $this->id . ' trackingCode'], $this->heard());
        static::assertSame([[0, 1, 17, 17, 'first']], $this->history());
    }

    /**
     * An order object loaded before does not bring an old status back.
     */
    public function testOrderLoadedBefore(): void
    {
        $order = $this->getContainer()->get('models')->find(Order::class, $this->id);
        static::assertInstanceOf(Order::class, $order);
        $this->connection->update('s_order', ['status' => 5], ['id' => $this->id]);
        $result = $this->writer()->change('AcmeShipping', $this->id, new OrderStatusUpdate(0));
        static::assertSame([5, 0], [$result->status?->orderFrom, $result->status?->orderTo]);
        static::assertSame([[5, 0, 17, 17, '']], $this->history());
        static::assertSame(0, $order->getOrderStatus()->getId());
    }

    public function testUnknownOrdersAndStatuses(): void
    {
        $writer = $this->writer();
        $this->refused(UnknownOrderException::class, static fn () => $writer->change('AcmeShipping', 2147483000, new OrderStatusUpdate(1)));
        // Cancelled in the checkout
        $this->connection->update('s_order', ['status' => -1], ['id' => $this->id]);
        $this->refused(UnknownOrderException::class, fn () => $writer->change('AcmeShipping', $this->id, new OrderStatusUpdate(1)));
        $this->connection->update('s_order', ['status' => 0], ['id' => $this->id]);
        // Not existing, of the other kind, "cancelled"
        foreach ([[99999, null], [12, null], [-1, null], [null, 1], [1, 99999]] as [$order, $payment]) {
            $this->refused(UnknownOrderStatusException::class, fn () => $writer->change('AcmeShipping', $this->id, new OrderStatusUpdate($order, $payment)));
        }
        $this->refused(InvalidArgumentException::class, fn () => $writer->change('', $this->id, new OrderStatusUpdate(1)));
        $this->refused(InvalidArgumentException::class, static fn () => new OrderStatusUpdate(trackingCode: "A\nB"));
        static::assertSame([], $this->history());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT status FROM s_order WHERE id = ?', [$this->id]));
    }

    public function testRollsBackWithTheCaller(): void
    {
        $this->listen();
        try {
            $this->connection->transactional(function (): void {
                $this->writer()->change('AcmeShipping', $this->id, new OrderStatusUpdate(1));
                throw new RuntimeException('The plugin changed its mind.');
            });
        } catch (RuntimeException) {
        }
        static::assertSame([[], []], [$this->history(), $this->heard()]);
        // The loaded order still has the lost status, the next change must not believe it
        static::assertTrue($this->writer()->change('AcmeShipping', $this->id, new OrderStatusUpdate(1))->changed());
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT status FROM s_order WHERE id = ?', [$this->id]));
        static::assertCount(1, $this->history());
    }

    /**
     * @param class-string     $exception
     * @param Closure(): mixed $change
     */
    private function refused(string $exception, Closure $change): void
    {
        try {
            $change();
        } catch (InvalidArgumentException|UnknownOrderException|UnknownOrderStatusException $caught) {
            static::assertInstanceOf($exception, $caught);

            return;
        }
        static::fail($exception . ' was expected.');
    }

    private function writer(): OrderStatusWriter
    {
        return $this->getContainer()->get(OrderStatusWriter::class);
    }

    /**
     * @return list<array{int, int, int, int, string}>
     */
    private function history(): array
    {
        return array_map(static fn (array $row): array => [
            (int) $row['previous_order_status_id'], (int) $row['order_status_id'], (int) $row['previous_payment_status_id'], (int) $row['payment_status_id'], (string) $row['comment'],
        ], $this->connection->fetchAllAssociative('SELECT * FROM s_order_history WHERE orderID = ? ORDER BY id', [$this->id]));
    }
}
