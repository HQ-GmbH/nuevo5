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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Withdrawal\WithdrawalInput;
use Nuevo5\Components\Withdrawal\WithdrawalService;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Components\Withdrawal\WithdrawalFixtureTrait;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Withdrawals without an order (/v1/orders/withdrawals): list, processing, assignment to an order and back.
 */
class UnassignedWithdrawalApiTest extends TestCase
{
    use AdminApiBehaviour;
    use WithdrawalFixtureTrait;

    /**
     * What the consumer entered, and the proof of receipt
     */
    private const DECLARATION = 'SELECT shop_id, customer_id, order_number, name, email, scope, positions, received_at, receipt_sent_at FROM s_nuevo5_withdrawal WHERE id = ?';

    private Connection $connection;

    private string $number;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->number = 'N5W' . bin2hex(random_bytes(4));
    }

    public function testListSearchAndState(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, 1);
        $matching = $this->submit($this->number);
        $typo = $this->submit($this->number . 'x', 'Erika Tippfehler');
        static::assertSame($orderId, $matching['orderId']);
        static::assertNull($typo['orderId']);

        $this->signIn();
        $list = $this->requestJson(200, 'GET', '/v1/orders/withdrawals?limit=1')['data'];
        static::assertSame([$typo['id'], $this->number . 'x', 'Erika Tippfehler', 'test@example.com', 'nur der Becher', false, null], [
            $list[0]['id'], $list[0]['orderNumber'], $list[0]['name'], $list[0]['email'], $list[0]['scope'], $list[0]['processed'], $list[0]['processedAt'],
        ]);
        static::assertNotNull($list[0]['shop']);
        static::assertArrayNotHasKey('customerId', $list[0]);
        foreach (['q=' . $this->number, 'q=Tippfehler', 'q=test@example.com', 'filter[processed]=false', 'filter[shopId]=1', 'filter[orderNumber]=' . $this->number . 'x'] as $query) {
            static::assertContains($typo['id'], $this->ids($query), $query);
            static::assertNotContains($matching['id'], $this->ids($query), $query);
        }
        static::assertNotContains($typo['id'], $this->ids('filter[processed]=true'));

        $path = '/v1/orders/withdrawals/' . $typo['id'];
        $marked = $this->requestJson(200, 'PUT', $path, ['processed' => true]);
        static::assertTrue($marked['processed']);
        static::assertNotSame('', (string) $marked['processedBy']);
        static::assertContains($typo['id'], $this->ids('filter[processed]=true'));
        static::assertNotContains($typo['id'], $this->ids('filter[processed]=false'));
        $opened = $this->requestJson(200, 'PUT', $path, ['processed' => false]);
        static::assertSame([false, null, null], [$opened['processed'], $opened['processedAt'], $opened['processedBy']]);

        // Those of an order are changed at the order
        $this->requestJson(404, 'PUT', '/v1/orders/withdrawals/' . $matching['id'], ['processed' => true]);
        $this->requestJson(404, 'GET', '/v1/orders/withdrawals/' . $matching['id'] . '/suggestions');
        foreach ([[], ['processed' => 1], ['processed' => true, 'name' => 'x']] as $body) {
            $this->requestJson(422, 'PUT', $path, $body);
        }
    }

    public function testAssignmentKeepsTheDeclarationAndCanBeUndone(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, 1);
        $otherId = $this->createOrder($this->connection, $this->number . 'b', 1);
        $id = $this->submit($this->number . 'x')['id'];
        $declaration = $this->connection->fetchAssociative(self::DECLARATION, [$id]);

        $this->signIn();
        $path = '/v1/orders/withdrawals/' . $id;
        static::assertSame(['id' => $id, 'orderId' => $orderId], $this->requestJson(200, 'POST', $path . '/assign', ['orderId' => $orderId]));
        static::assertSame($declaration, $this->connection->fetchAssociative(self::DECLARATION, [$id]));
        static::assertNotContains($id, $this->ids('q=' . $this->number));
        $atOrder = $this->requestJson(200, 'GET', '/v1/orders/' . $orderId . '/withdrawals')['items'];
        static::assertSame([$id, $this->number . 'x'], [$atOrder[0]['id'], $atOrder[0]['orderNumber']]);
        static::assertNotNull($atOrder[0]['assignedAt']);
        static::assertNotSame('', (string) $atOrder[0]['assignedBy']);
        static::assertStringContainsString('von Hand zugeordnet', $this->comment($orderId));
        static::assertSame([$orderId], array_column($this->requestJson(200, 'GET', '/v1/orders?filter[openWithdrawal]=true&filter[id]=' . $orderId)['data'], 'id'));

        // Somebody else was faster
        static::assertSame('already_assigned', $this->requestJson(409, 'POST', $path . '/assign', ['orderId' => $otherId])['code']);
        static::assertSame('', $this->comment($otherId));

        $this->requestJson(404, 'POST', '/v1/orders/' . $otherId . '/withdrawals/' . $id . '/unassign');
        $back = $this->requestJson(200, 'POST', '/v1/orders/' . $orderId . '/withdrawals/' . $id . '/unassign');
        static::assertSame([null, null], [$back['assignedAt'], $back['assignedBy']]);
        static::assertContains($id, $this->ids('q=' . $this->number));
        static::assertStringContainsString('aufgehoben', $this->comment($orderId));
        static::assertSame($declaration, $this->connection->fetchAssociative(self::DECLARATION, [$id]));
    }

    public function testOnlyRealOrdersAndOnlyAssignmentsByHand(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, 1);
        $matched = $this->submit($this->number)['id'];
        $cancelledCheckout = $this->createOrder($this->connection, $this->number . 'c', 1, -1);
        $id = $this->submit($this->number . 'x')['id'];

        $this->signIn();
        // What was matched on receipt stays with its order
        $this->requestJson(404, 'POST', '/v1/orders/' . $orderId . '/withdrawals/' . $matched . '/unassign');
        static::assertSame($orderId, (int) $this->connection->fetchOne('SELECT order_id FROM s_nuevo5_withdrawal WHERE id = ?', [$matched]));

        $path = '/v1/orders/withdrawals/' . $id . '/assign';
        foreach ([999999999, $cancelledCheckout] as $unknown) {
            static::assertSame([['field' => 'orderId', 'code' => 'not_found']], $this->requestJson(422, 'POST', $path, ['orderId' => $unknown])['errors']);
        }
        foreach ([[], ['orderId' => '5'], ['orderId' => 0], ['orderId' => $orderId, 'name' => 'x']] as $body) {
            $this->requestJson(422, 'POST', $path, $body);
        }
        $this->requestJson(404, 'POST', '/v1/orders/withdrawals/999999999/assign', ['orderId' => $orderId]);
        static::assertNull($this->connection->fetchOne('SELECT order_id FROM s_nuevo5_withdrawal WHERE id = ?', [$id]) ?: null);
    }

    public function testSuggestsOrdersByNumberAndMailAddress(): void
    {
        $sameCustomer = $this->createOrder($this->connection, $this->number, 1);
        $this->connection->update('s_order', ['ordertime' => '2099-01-01 10:00:00'], ['id' => $sameCustomer]);
        $sameNumber = $this->createOrder($this->connection, $this->number . 'n', 2);
        $this->connection->update('s_order', ['ordertime' => '2020-01-01 10:00:00'], ['id' => $sameNumber]);
        $id = $this->submit($this->number . 'n')['id'];

        $this->signIn();
        $items = $this->requestJson(200, 'GET', '/v1/orders/withdrawals/' . $id . '/suggestions')['items'];
        static::assertSame([[$sameNumber, true, false], [$sameCustomer, false, true]], array_map(static fn (array $item): array => [$item['id'], $item['numberMatches'], $item['emailMatches']], \array_slice($items, 0, 2)));
        static::assertLessThanOrEqual(10, \count($items));
    }

    /**
     * The order is deleted, the declaration stays as a proof and can be found here.
     */
    public function testWithdrawalOfADeletedOrderIsListed(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, 1);
        $id = $this->submit($this->number)['id'];
        $this->connection->delete('s_order', ['id' => $orderId]);

        $this->signIn();
        static::assertContains($id, $this->ids('q=' . $this->number));
    }

    public function testChangesNeedTheirPrivilege(): void
    {
        $orderId = $this->createOrder($this->connection, $this->number, 1);
        $id = $this->submit($this->number . 'x')['id'];

        $this->signInWithPrivileges(['order' => ['read']]);
        static::assertContains($id, $this->ids('q=' . $this->number));
        $this->requestJson(403, 'PUT', '/v1/orders/withdrawals/' . $id, ['processed' => true]);
        $this->requestJson(403, 'POST', '/v1/orders/withdrawals/' . $id . '/assign', ['orderId' => $orderId]);
        $this->signInWithPrivileges(['customer' => ['read']]);
        $this->requestJson(403, 'GET', '/v1/orders/withdrawals');
        $this->requestJson(403, 'GET', '/v1/orders/withdrawals/' . $id . '/suggestions');
    }

    /**
     * @return array{id: int, orderId: int|null}
     */
    private function submit(string $number, string $name = 'Max Mustermann'): array
    {
        $withdrawal = $this->getContainer()->get(WithdrawalService::class)->submit(new WithdrawalInput($name, 'test@example.com', $number, 'nur der Becher', []), 1, null);

        return ['id' => (int) $withdrawal['id'], 'orderId' => $withdrawal['orderId']];
    }

    /**
     * @return list<int>
     */
    private function ids(string $query): array
    {
        return array_column($this->requestJson(200, 'GET', '/v1/orders/withdrawals?limit=100&' . $query)['data'], 'id');
    }

    private function comment(int $orderId): string
    {
        return (string) $this->connection->fetchOne('SELECT internalcomment FROM s_order WHERE id = ?', [$orderId]);
    }
}
