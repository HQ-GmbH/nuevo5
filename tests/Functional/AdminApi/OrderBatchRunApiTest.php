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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Order\OrderBatchItem;
use Nuevo5\AdminApi\Order\OrderBatchRuns;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batch processing of orders in the background through the Admin API and the worker (docs/admin-api/orders.md):
 * results, pausing, cancelling, a locked user, and an interrupted order whose mail is not sent again.
 */
class OrderBatchRunApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private FilesystemOperator $files;

    private string $marker;

    /**
     * @var list<int>
     */
    private array $orders = [];

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->files = $container->get('shopware.filesystem.private');
        $this->marker = 'n5b' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        // the rows go with the transaction, the files written by the tests are removed here
        if ($this->orders !== []) {
            foreach ($this->connection->fetchFirstColumn('SELECT hash FROM s_order_documents WHERE orderID IN (' . implode(',', $this->orders) . ')') as $hash) {
                $file = sprintf('documents/%s.pdf', basename((string) $hash));
                if ((string) $hash !== '' && $this->files->fileExists($file)) {
                    $this->files->delete($file);
                }
            }
        }
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testRunWithStatusDocumentAndMail(): void
    {
        $a = $this->insertOrder('A');
        $b = $this->insertOrder('B');
        $cancelled = $this->insertOrder('C');
        $this->connection->update('s_order', ['status' => -1], ['id' => $cancelled]);
        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $invoice = $this->typeId('invoice');
        $body = ['orderIds' => [$a, $b, $cancelled], 'orderStatusId' => 1, 'document' => ['typeId' => $invoice], 'mail' => true, 'attachDocument' => true, 'sendMail' => true];

        static::assertSame(403, $this->request('POST', '/v1/orders/batch/runs', $cookies, [], $body)->getStatusCode(), 'without CSRF token');
        $response = $this->request('POST', '/v1/orders/batch/runs', $cookies, $writing, ['orderIds' => [$a], 'orderStatusId' => 1, 'sendMail' => true]);
        static::assertSame([['field' => 'sendMail', 'code' => 'mail']], $this->decode($response)['errors']);
        static::assertSame(422, $this->request('POST', '/v1/orders/batch', $cookies, $writing, $body)->getStatusCode(), '"sendMail" only in the background');

        $response = $this->request('POST', '/v1/orders/batch/runs', $cookies, $writing, $body);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $run = $this->decode($response);
        $path = '/v1/orders/batch/runs/' . $run['id'];
        static::assertSame(['open', 3, 0, true], [$run['status'], $run['total'], $run['processed'], $run['background']]);
        static::assertSame(1, $run['operations']['orderStatus']['id']);
        static::assertSame($invoice, $run['operations']['document']['id']);
        $response = $this->request('POST', '/v1/orders/batch/runs', $cookies, $writing, ['orderIds' => [$b], 'orderStatusId' => 2]);
        static::assertSame(409, $response->getStatusCode());
        static::assertSame('orders_in_run', $this->decode($response)['code']);
        static::assertSame(409, $this->request('DELETE', $path, $cookies, $writing)->getStatusCode(), 'an open run is not deleted');

        $this->work();
        $run = $this->decode($this->request('GET', $path, $cookies));
        static::assertSame('done', $run['status'], (string) json_encode($run));
        static::assertFalse($run['background']);
        static::assertSame(2, $run['states']['done'], (string) json_encode($run));
        static::assertSame(1, $run['states']['failed']);
        static::assertSame(2, $run['mails']['sent']);
        static::assertSame(1, $run['mergeParts']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT status FROM s_order WHERE id = ?', [$a]));
        $userId = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        static::assertSame($userId, (int) $this->connection->fetchOne('SELECT userID FROM s_order_history WHERE orderID = ? ORDER BY id DESC LIMIT 1', [$a]), 'history with the user of the run');

        $items = $this->decode($this->request('GET', $path . '/items', $cookies));
        static::assertSame(3, $items['meta']['total']);
        static::assertSame([$a, 'done', 'sent', 'sORDERSTATEMAIL1'], [$items['data'][0]['orderId'], $items['data'][0]['state'], $items['data'][0]['mailState'], $items['data'][0]['mailTemplate']]);
        static::assertSame((string) $this->connection->fetchOne('SELECT docID FROM s_order_documents WHERE orderID = ? AND type = ?', [$a, $invoice]), $items['data'][0]['document']['number']);
        static::assertNotSame($items['data'][0]['document']['number'], $items['data'][1]['document']['number']);
        $failed = $this->decode($this->request('GET', $path . '/items?state=failed,unclear', $cookies));
        static::assertSame([$cancelled], array_column($failed['data'], 'orderId'));
        static::assertSame('not_found', $failed['data'][0]['error']);
        static::assertSame(422, $this->request('GET', $path . '/items?state=x', $cookies)->getStatusCode());

        $merged = $this->request('GET', $path . '/merged', $cookies);
        static::assertSame(200, $merged->getStatusCode());
        static::assertStringStartsWith('%PDF', (string) $merged->getContent());
        static::assertSame(404, $this->request('GET', $path . '/merged?part=2', $cookies)->getStatusCode());
        static::assertContains($run['id'], array_column($this->decode($this->request('GET', '/v1/orders/batch/runs', $cookies))['data'], 'id'));
        foreach (['pause', 'resume', 'cancel'] as $action) {
            $response = $this->request('POST', $path . '/' . $action, $cookies, $writing);
            static::assertSame([409, 'closed'], [$response->getStatusCode(), $this->decode($response)['code']], $action . ' after the end');
        }

        static::assertSame(204, $this->request('DELETE', $path, $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('GET', $path, $cookies)->getStatusCode());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . OrderBatchRuns::ITEMS . ' WHERE run_id = ?', [$run['id']]));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ?', [$a]), 'documents stay');
    }

    public function testInterruptedOrdersAreNotRepeated(): void
    {
        $mail = $this->insertOrder('A');
        $document = $this->insertOrder('B');
        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $invoice = $this->typeId('invoice');
        $run = $this->decode($this->request('POST', '/v1/orders/batch/runs', $cookies, $writing, ['orderIds' => [$mail, $document], 'document' => ['typeId' => $invoice], 'mail' => true, 'sendMail' => true]));
        // As after a crash: while sending the first mail, and after the row of the second document was written
        $this->connection->update(OrderBatchRuns::ITEMS, ['step' => OrderBatchItem::STEP_MAIL_STARTED, 'attempts' => 1], ['run_id' => (int) $run['id'], 'order_id' => $mail]);
        $this->connection->update(OrderBatchRuns::ITEMS, ['step' => OrderBatchItem::STEP_DOCUMENT_STARTED, 'attempts' => 1, 'document_before' => 0], ['run_id' => (int) $run['id'], 'order_id' => $document]);
        $this->connection->insert('s_order_documents', ['date' => '2026-01-02', 'type' => $invoice, 'userID' => 1, 'orderID' => $document, 'amount' => 1, 'docID' => '0', 'hash' => '']);
        $number = $this->connection->fetchOne("SELECT number FROM s_order_number WHERE name = 'doc_0'");

        $this->work();
        $items = $this->decode($this->request('GET', '/v1/orders/batch/runs/' . $run['id'] . '/items', $cookies))['data'];
        static::assertSame(['unclear', 'mail_unclear', 'unclear'], [$items[0]['state'], $items[0]['error'], $items[0]['mailState']]);
        static::assertSame(['unclear', 'document_unclear', 'none'], [$items[1]['state'], $items[1]['error'], $items[1]['mailState']]);
        static::assertSame($number, $this->connection->fetchOne("SELECT number FROM s_order_number WHERE name = 'doc_0'"), 'no number taken');
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ?', [$document]));

        // A person found out that the mail had arrived
        $path = '/v1/orders/batch/runs/' . $run['id'] . '/orders/';
        static::assertSame(422, $this->request('PUT', $path . $mail . '/mail-state', $cookies, $writing, ['mailState' => 'draft'])->getStatusCode());
        $item = $this->decode($this->request('PUT', $path . $mail . '/mail-state', $cookies, $writing, ['mailState' => 'sent']));
        static::assertSame(['done', 'sent', null], [$item['state'], $item['mailState'], $item['error']]);
        static::assertSame(409, $this->request('PUT', $path . $mail . '/mail-state', $cookies, $writing, ['mailState' => 'sent'])->getStatusCode());
        static::assertSame(404, $this->request('PUT', $path . '999999999/mail-state', $cookies, $writing, ['mailState' => 'sent'])->getStatusCode());
    }

    /**
     * Without this the order would look as if nothing had happened, and a new run would send its mail a second time.
     */
    public function testCancellingReportsTheInterruptedOrder(): void
    {
        $mail = $this->insertOrder('A');
        $waiting = $this->insertOrder('B');
        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $invoice = $this->typeId('invoice');
        $run = $this->decode($this->request('POST', '/v1/orders/batch/runs', $cookies, $writing, ['orderIds' => [$mail, $waiting], 'document' => ['typeId' => $invoice], 'mail' => true, 'sendMail' => true]));
        $path = '/v1/orders/batch/runs/' . $run['id'];
        $this->connection->update(OrderBatchRuns::ITEMS, ['step' => OrderBatchItem::STEP_MAIL_STARTED, 'attempts' => 1], ['run_id' => (int) $run['id'], 'order_id' => $mail]);

        $run = $this->decode($this->request('POST', $path . '/cancel', $cookies, $writing));
        static::assertSame(['cancelled', false, 1, 1], [$run['status'], $run['background'], $run['states']['unclear'], $run['states']['open']]);
        static::assertSame(1, $run['mergeParts'], 'the document of an order with an unclear mail is complete');
        $items = $this->decode($this->request('GET', $path . '/items', $cookies))['data'];
        static::assertSame(['mail_unclear', 'unclear', null], [$items[0]['error'], $items[0]['mailState'], $items[1]['error']]);
        static::assertSame([$mail], (new OrderBatchRuns($this->connection))->mergePart((int) $run['id'], 1, 200));

        // The worker was on the run while it was cancelled and was interrupted then: it reports the order later
        $this->connection->update(OrderBatchRuns::RUNS, ['background' => 1], ['id' => (int) $run['id']]);
        $this->connection->update(OrderBatchRuns::ITEMS, ['step' => OrderBatchItem::STEP_STATUS_DONE], ['run_id' => (int) $run['id'], 'order_id' => $waiting]);
        $this->work();
        $run = $this->decode($this->request('GET', $path, $cookies));
        static::assertSame([false, null, 1, 0], [$run['background'], $run['backgroundError'], $run['states']['failed'], $run['states']['open']]);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID IN (?, ?)', [$mail, $waiting]), 'nothing was done');
    }

    public function testPauseCancelAndLockedUser(): void
    {
        $order = $this->insertOrder('A');
        $writing = ['HTTP_X_CSRF_TOKEN' => $this->login()];
        $cookies = $this->sessionCookie();
        $run = $this->decode($this->request('POST', '/v1/orders/batch/runs', $cookies, $writing, ['orderIds' => [$order], 'orderStatusId' => 2]));
        $path = '/v1/orders/batch/runs/' . $run['id'];
        static::assertFalse($this->decode($this->request('POST', $path . '/pause', $cookies, $writing))['background']);
        $this->work();
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT status FROM s_order WHERE id = ?', [$order]), 'paused');
        static::assertTrue($this->decode($this->request('POST', $path . '/resume', $cookies, $writing))['background']);

        // The user of the run is deactivated before the worker gets to it
        $this->connection->update('s_core_auth', ['active' => 0], ['username' => 'demo']);
        $this->work();
        $this->connection->update('s_core_auth', ['active' => 1], ['username' => 'demo']);
        $row = $this->connection->fetchAssociative('SELECT status, background, background_error FROM ' . OrderBatchRuns::RUNS . ' WHERE id = ?', [$run['id']]);
        static::assertIsArray($row);
        static::assertSame(['open', 0, 'user_locked'], [$row['status'], (int) $row['background'], $row['background_error']]);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT status FROM s_order WHERE id = ?', [$order]));

        static::assertSame('cancelled', $this->decode($this->request('POST', $path . '/cancel', $cookies, $writing))['status']);
        $this->work();
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT status FROM s_order WHERE id = ?', [$order]), 'cancelled');

        // Retention
        $runs = $this->getContainer()->get(BackgroundRuns::class);
        static::assertContains('order_batch', $runs->types());
        $store = new OrderBatchRuns($this->connection);
        $store->cleanup(new DateTimeImmutable('-1 day'));
        static::assertNotNull($store->find((int) $run['id']));
        $store->cleanup(new DateTimeImmutable('+1 day'));
        static::assertNull($store->find((int) $run['id']));
    }

    private function work(): void
    {
        $result = $this->getContainer()->get(BackgroundRuns::class)->work(60.0, BackgroundRuns::VIA_CONSOLE);
        static::assertFalse($result['busy']);
    }

    private function typeId(string $key): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_core_documents WHERE `key` = ?', [$key]);
    }

    /**
     * A copy of the first order of the test shop with its addresses and first position.
     */
    private function insertOrder(string $suffix): int
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1 ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        $source = (int) $order['id'];
        unset($order['id']);
        $id = $this->insertRow('s_order', array_merge($order, ['ordernumber' => $this->marker . $suffix, 'status' => 0, 'cleared' => 17]));
        foreach (['s_order_billingaddress', 's_order_shippingaddress', 's_order_details'] as $table) {
            $row = $this->connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE orderID = ? ORDER BY id LIMIT 1', [$source]);
            if (\is_array($row)) {
                unset($row['id']);
                $row['orderID'] = $id;
                if ($table === 's_order_details') {
                    $row['ordernumber'] = $this->marker . $suffix;
                }
                $this->insertRow($table, $row);
            }
        }

        $this->orders[] = $id;

        return $id;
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
