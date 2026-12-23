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
use Nuevo5\Components\Withdrawal\WithdrawalInput;
use Nuevo5\Components\Withdrawal\WithdrawalService;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Components\Withdrawal\WithdrawalFixtureTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Withdrawals of an order through the Admin API (R1, /v1/orders/{id}/withdrawals).
 */
class OrderWithdrawalApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use WithdrawalFixtureTrait;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $csrfToken = '';

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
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

    public function testWithdrawalsOfAnOrder(): void
    {
        $number = 'N5W' . bin2hex(random_bytes(4));
        $orderId = $this->createOrder($this->connection, $number, 1);
        $positions = $this->positionIds($this->connection, $orderId);
        $this->getContainer()->get(WithdrawalService::class)->submit(new WithdrawalInput('Max Mustermann', 'max@example.com', $number, 'und das Zubehör', [$positions[1]]), 1, 1);

        $response = $this->request('GET', '/v1/orders/' . $orderId . '/withdrawals');
        static::assertSame(401, $response->getStatusCode());

        $this->login();
        $response = $this->request('GET', '/v1/orders/' . $orderId . '/withdrawals', $this->sessionCookie());
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $items = $this->decode($response)['items'];
        static::assertCount(1, $items);
        static::assertSame('Max Mustermann', $items[0]['name']);
        static::assertSame('max@example.com', $items[0]['email']);
        static::assertSame($number, $items[0]['orderNumber']);
        static::assertSame('und das Zubehör', $items[0]['scope']);
        static::assertSame([['id' => $positions[1], 'number' => 'N5W-B', 'name' => 'Teller', 'quantity' => 1]], $items[0]['positions']);
        static::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $items[0]['receivedAt']);
        static::assertArrayHasKey('receiptSentAt', $items[0]);
        static::assertNull($items[0]['processedAt']);
        static::assertNull($items[0]['processedBy']);

        static::assertSame(404, $this->request('GET', '/v1/orders/999999999/withdrawals', $this->sessionCookie())->getStatusCode());
    }

    public function testMarkingAsProcessedAndOpeningAgain(): void
    {
        $number = 'N5W' . bin2hex(random_bytes(4));
        $orderId = $this->createOrder($this->connection, $number, 1);
        $otherId = $this->createOrder($this->connection, 'N5W' . bin2hex(random_bytes(4)), 1);
        $service = $this->getContainer()->get(WithdrawalService::class);
        $first = (int) $service->submit(new WithdrawalInput('Max Mustermann', 'max@example.com', $number, '', []), 1, 1)['id'];
        $second = (int) $service->submit(new WithdrawalInput('Max Mustermann', 'max@example.com', $number, '', []), 1, 1)['id'];
        $path = '/v1/orders/' . $orderId . '/withdrawals/';
        static::assertSame(401, $this->request('PUT', $path . $first, [], [], ['processed' => true])->getStatusCode());

        $this->login();
        static::assertSame([true, false], $this->filters($orderId));

        $marked = $this->put($path . $first, ['processed' => true]);
        static::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $marked['processedAt']);
        static::assertNotSame('', $marked['processedBy']);
        static::assertSame([true, false], $this->filters($orderId), 'The second withdrawal is still open');

        // the first time stays
        $this->connection->update('s_nuevo5_withdrawal', ['processed_at' => '2026-01-02 03:04:05'], ['id' => $first]);
        static::assertSame('2026-01-02 03:04:05', $this->put($path . $first, ['processed' => true])['processedAt']);

        $this->put($path . $second, ['processed' => true]);
        static::assertSame([false, true], $this->filters($orderId));

        $opened = $this->put($path . $second, ['processed' => false]);
        static::assertNull($opened['processedAt']);
        static::assertNull($opened['processedBy']);
        static::assertSame([true, false], $this->filters($orderId));

        $this->connection->update('s_order', ['status' => 4], ['id' => $orderId]);
        static::assertSame([false, true], $this->filters($orderId), 'A cancelled order settles the withdrawal');
        static::assertSame([false, false], $this->filters($otherId), 'An order without a withdrawal is in neither list');

        static::assertSame(404, $this->send('/v1/orders/' . $otherId . '/withdrawals/' . $first, ['processed' => false])->getStatusCode());
        static::assertSame('2026-01-02 03:04:05', $this->connection->fetchOne('SELECT processed_at FROM s_nuevo5_withdrawal WHERE id = ?', [$first]));
        foreach ([[], ['processed' => 1], ['processed' => true, 'name' => 'x']] as $body) {
            static::assertSame(422, $this->send($path . $first, $body)->getStatusCode());
        }
    }

    /**
     * @return array{bool, bool} whether the order is found with "openWithdrawal" and with "processedWithdrawal"
     */
    private function filters(int $orderId): array
    {
        $found = static fn (Response $response): bool => \in_array($orderId, array_column(json_decode((string) $response->getContent(), true)['data'], 'id'), true);

        return [
            $found($this->request('GET', '/v1/orders?filter[id]=' . $orderId . '&filter[openWithdrawal]=true', $this->sessionCookie())),
            $found($this->request('GET', '/v1/orders?filter[id]=' . $orderId . '&filter[processedWithdrawal]=true', $this->sessionCookie())),
        ];
    }

    /**
     * @param array<string, mixed> $json
     *
     * @return array<string, mixed>
     */
    private function put(string $path, array $json): array
    {
        $response = $this->send($path, $json);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return $this->decode($response);
    }

    /**
     * @param array<string, mixed> $json
     */
    private function send(string $path, array $json): Response
    {
        return $this->request('PUT', $path, $this->sessionCookie(), ['HTTP_X_CSRF_TOKEN' => $this->csrfToken], $json);
    }

    private function login(): void
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $this->csrfToken = (string) $this->decode($response)['csrfToken'];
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
