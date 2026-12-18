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
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Order list, positions, documents and deleting (step C3b1) through the Admin API (docs/admin-api/README.md).
 */
class OrderApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->marker = 'n5o' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testListSearchFilterAndSort(): void
    {
        $customerId = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $first = $this->insertOrder($customerId, 'A', '2025-03-10 09:00:00', 100.5, 0, 17);
        $second = $this->insertOrder($customerId, 'B', '2025-05-20 18:30:00', 20.0, 2, 12);
        $this->insertOrder($customerId, 'C', '2025-05-21 10:00:00', 999.0, -1, 17);
        $this->insertPosition($first, $this->marker . 'ART1', 2, 10.0);
        $this->insertPosition($second, $this->marker . 'ART2', 1, 20.0);
        $this->insertDocument($second, $this->marker . 'DOC');
        $this->connection->update('s_order', ['internalcomment' => $this->marker . ' Rückruf'], ['id' => $first]);
        $this->login();
        $cookies = $this->sessionCookie();
        $mine = '&filter[number][contains]=' . $this->marker;

        // Cancelled orders (-1) are not in the list; newest first
        $response = $this->request('GET', '/v1/orders?limit=10' . $mine, $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $list = $this->decode($response);
        static::assertSame(2, $list['meta']['total']);
        static::assertSame([$this->marker . 'B', $this->marker . 'A'], array_column($list['data'], 'number'));
        $order = $list['data'][0];
        static::assertSame('2025-05-20 18:30:00', $order['orderTime']);
        static::assertSame(20.0, $order['invoiceAmount']);
        static::assertSame(2, $order['orderStatus']['id']);
        static::assertNotSame('', $order['orderStatus']['name']);
        static::assertSame(12, $order['paymentStatus']['id']);
        static::assertSame($customerId, $order['customer']['id']);
        static::assertFalse($order['customer']['deleted']);

        $sorted = $this->decode($this->request('GET', '/v1/orders?sort=invoiceAmount' . $mine, $cookies));
        static::assertSame([20.0, 100.5], array_column($sorted['data'], 'invoiceAmount'));

        // Search in comments, document numbers; filters on the positions and the states
        $found = $this->decode($this->request('GET', '/v1/orders?q=' . urlencode($this->marker . ' Rück'), $cookies));
        static::assertSame([$first], array_column($found['data'], 'id'));
        $found = $this->decode($this->request('GET', '/v1/orders?q=' . $this->marker . 'DOC', $cookies));
        static::assertSame([$second], array_column($found['data'], 'id'));
        $found = $this->decode($this->request('GET', '/v1/orders?filter[articleNumber][contains]=' . $this->marker . 'ART1', $cookies));
        static::assertSame([$first], array_column($found['data'], 'id'));
        $found = $this->decode($this->request('GET', '/v1/orders?filter[orderStatusId]=2' . $mine, $cookies));
        static::assertSame([$second], array_column($found['data'], 'id'));
        $found = $this->decode($this->request('GET', '/v1/orders?filter[orderTime][gte]=2025-04-01&filter[orderTime][lt]=2025-06-01' . $mine, $cookies));
        static::assertSame([$second], array_column($found['data'], 'id'));

        foreach (['?sort=comment', '?filter[articleNumber]=x', '?filter[invoiceAmount]=1', '?limit=501'] as $invalid) {
            static::assertSame(400, $this->request('GET', '/v1/orders' . $invalid, $cookies)->getStatusCode(), $invalid);
        }

        $schema = $this->decode($this->request('GET', '/v1/orders/schema', $cookies));
        static::assertSame('-orderTime', $schema['defaultSort']);
        $options = $this->decode($this->request('GET', '/v1/orders/filter-options', $cookies));
        foreach (['orderStates', 'paymentStates', 'payments', 'dispatches', 'shops', 'countries', 'customerGroups', 'suppliers', 'partners'] as $key) {
            static::assertArrayHasKey($key, $options);
        }
        static::assertNotContains(-1, array_column($options['orderStates'], 'id'));
    }

    public function testPositionsDocumentsAndDelete(): void
    {
        $customerId = (int) $this->connection->fetchOne('SELECT id FROM s_user ORDER BY id LIMIT 1');
        $id = $this->insertOrder($customerId, 'D', '2025-06-01 12:00:00', 30.0, 0, 17);
        $cancelled = $this->insertOrder($customerId, 'E', '2025-06-02 12:00:00', 30.0, -1, 17);
        $this->insertPosition($id, $this->marker . 'ART3', 3, 9.99);
        $this->insertDocument($id, $this->marker . 'DOC2');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $positions = $this->decode($this->request('GET', '/v1/orders/' . $id . '/positions', $cookies))['items'];
        static::assertCount(1, $positions);
        static::assertSame($this->marker . 'ART3', $positions[0]['number']);
        static::assertSame(3, $positions[0]['quantity']);
        static::assertSame(29.97, $positions[0]['total']);

        $documents = $this->decode($this->request('GET', '/v1/orders/' . $id . '/documents', $cookies))['items'];
        static::assertSame([$this->marker . 'DOC2'], array_column($documents, 'number'));
        static::assertArrayNotHasKey('hash', $documents[0]);

        // Cancelled orders and unknown ids are not reachable
        static::assertSame(404, $this->request('GET', '/v1/orders/' . $cancelled . '/positions', $cookies)->getStatusCode());
        static::assertSame(404, $this->request('DELETE', '/v1/orders/' . $cancelled, $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/orders/999999999/documents', $cookies)->getStatusCode());

        static::assertSame(403, $this->request('DELETE', '/v1/orders/' . $id, $cookies)->getStatusCode(), 'without CSRF token');
        static::assertSame(204, $this->request('DELETE', '/v1/orders/' . $id, $cookies, $writing)->getStatusCode());
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ?', [$id]));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_order_details WHERE orderID = ?', [$id]));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_order_documents WHERE orderID = ?', [$id]));
        static::assertSame(404, $this->request('DELETE', '/v1/orders/' . $id, $cookies, $writing)->getStatusCode());
    }

    /**
     * A copy of the first order of the test shop with its billing and shipping address, marked for the search.
     */
    private function insertOrder(int $customerId, string $suffix, string $time, float $amount, int $status, int $cleared): int
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        $source = (int) $order['id'];
        unset($order['id']);
        $id = $this->insertRow('s_order', array_merge($order, [
            'ordernumber' => $this->marker . $suffix,
            'userID' => $customerId,
            'ordertime' => $time,
            'invoice_amount' => $amount,
            'status' => $status,
            'cleared' => $cleared,
            'comment' => '',
            'customercomment' => '',
            'internalcomment' => '',
        ]));
        foreach (['s_order_billingaddress', 's_order_shippingaddress'] as $table) {
            $address = $this->connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE orderID = ?', [$source]);
            if (\is_array($address)) {
                unset($address['id']);
                $this->insertRow($table, array_merge($address, ['orderID' => $id, 'userID' => $customerId]));
            }
        }

        return $id;
    }

    private function insertPosition(int $orderId, string $number, int $quantity, float $price): void
    {
        $position = $this->connection->fetchAssociative('SELECT * FROM s_order_details ORDER BY id LIMIT 1');
        static::assertIsArray($position);
        unset($position['id']);
        $this->insertRow('s_order_details', array_merge($position, [
            'orderID' => $orderId,
            'ordernumber' => (string) $this->connection->fetchOne('SELECT ordernumber FROM s_order WHERE id = ?', [$orderId]),
            'articleordernumber' => $number,
            'quantity' => $quantity,
            'price' => $price,
        ]));
    }

    private function insertDocument(int $orderId, string $number): void
    {
        $this->connection->insert('s_order_documents', [
            'date' => '2025-06-01',
            'type' => 1,
            'userID' => (int) $this->connection->fetchOne('SELECT userID FROM s_order WHERE id = ?', [$orderId]),
            'orderID' => $orderId,
            'amount' => 30.0,
            'docID' => $number,
            'hash' => md5($number),
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insertRow(string $table, array $row): int
    {
        $columns = array_map(fn (string $column): string => $this->connection->quoteIdentifier($column), array_map('strval', array_keys($row)));
        $this->connection->executeStatement(
            'INSERT INTO ' . $this->connection->quoteIdentifier($table) . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')',
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }

    private function login(): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $csrf = $this->decode($response)['csrfToken'];
        static::assertIsString($csrf);

        return $csrf;
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => 'http://localhost'];
        }

        return $this->handler->handle(Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $json !== null ? (string) json_encode($json) : null));
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookie(): array
    {
        $session = $this->getContainer()->get('backendsession');

        return [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
