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
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batch processing of orders and cancelled orders (step C3b7) through the Admin API (docs/admin-api/orders.md):
 * status, documents and mail drafts per order, merged PDF, list and conversion of cancelled orders.
 */
class OrderBatchApiTest extends TestCase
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

    public function testBatchAndMergedDocuments(): void
    {
        $a = $this->insertOrder('A');
        $b = $this->insertOrder('B');
        $cancelled = $this->insertOrder('C');
        $this->connection->update('s_order', ['status' => -1], ['id' => $cancelled]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $invoice = $this->typeId('invoice');
        $deliveryNote = $this->typeId('delivery_note');

        // Validation
        static::assertSame(403, $this->request('POST', '/v1/orders/batch', $cookies, [], ['orderIds' => [$a], 'mail' => true])->getStatusCode(), 'without CSRF token');
        $response = $this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderStatusId' => -1, 'document' => ['typeId' => 999999, 'x' => 1], 'attachDocument' => 'yes', 'y' => 1]);
        static::assertSame(422, $response->getStatusCode());
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'orderIds', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'orderStatusId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'document.typeId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'document.x', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'attachDocument', 'code' => 'type'], $errors);
        static::assertContains(['field' => 'y', 'code' => 'unknown'], $errors);
        static::assertSame(422, $this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => range(1, 51), 'mail' => true])->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$a]])->getStatusCode(), 'nothing to do');

        // Status, invoice and mail draft; the cancelled order is not processed
        $response = $this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$a, $cancelled], 'paymentStatusId' => 12, 'document' => ['typeId' => $invoice], 'mail' => true, 'attachDocument' => true]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        [$first, $second] = $this->decode($response)['items'];
        static::assertTrue($first['ok'], (string) json_encode($first));
        static::assertSame($a, $first['id']);
        static::assertSame(12, $first['paymentStatus']['id']);
        static::assertSame(0, $first['orderStatus']['id']);
        static::assertIsArray($first['document']);
        static::assertNotSame('', $first['document']['number']);
        static::assertNull($first['documentSkipped']);
        static::assertSame([$first['document']['id']], $first['attachments']);
        static::assertFalse($first['mailError']);
        static::assertSame(12, (int) $this->connection->fetchOne('SELECT cleared FROM s_order WHERE id = ?', [$a]));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_history WHERE orderID = ? AND payment_status_id = 12', [$a]), 'status history');
        static::assertFalse($second['ok']);
        static::assertSame('not_found', $second['error']['code']);

        // Again: the status is set and no document is created or attached, so there is nothing to tell the customer
        $response = $this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$a], 'paymentStatusId' => 12, 'mail' => true]);
        $item = $this->decode($response)['items'][0];
        static::assertSame([true, null, 'nothing_changed', false], [$item['ok'], $item['mail'], $item['mailSkipped'], $item['mailError']]);

        // The invoice is kept as created (GoBD); a cancellation takes its number; B has no invoice to cancel
        $response = $this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$a], 'document' => ['typeId' => $invoice, 'overwrite' => true]]);
        $item = $this->decode($response)['items'][0];
        static::assertTrue($item['ok']);
        static::assertSame('accounting_document_exists', $item['documentSkipped']);
        static::assertNull($item['document']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ? AND type = ?', [$a, $invoice]));
        $response = $this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$a, $b], 'document' => ['typeId' => $this->typeId('cancellation')]]);
        [$first, $second] = $this->decode($response)['items'];
        static::assertTrue($first['ok'], (string) json_encode($first));
        static::assertSame((string) $this->connection->fetchOne('SELECT docID FROM s_order_documents WHERE orderID = ? AND type = ?', [$a, $invoice]), $first['document']['number']);
        static::assertFalse($second['ok']);
        static::assertSame('invoice_missing', $second['error']['code']);

        // Delivery notes: kept without overwrite, created again with it
        $this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$b], 'document' => ['typeId' => $deliveryNote]]);
        $item = $this->decode($this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$b], 'document' => ['typeId' => $deliveryNote]]))['items'][0];
        static::assertSame('document_exists', $item['documentSkipped']);
        $item = $this->decode($this->request('POST', '/v1/orders/batch', $cookies, $writing, ['orderIds' => [$b], 'document' => ['typeId' => $deliveryNote, 'overwrite' => true]]))['items'][0];
        static::assertNull($item['documentSkipped']);
        static::assertIsArray($item['document']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ? AND type = ?', [$b, $deliveryNote]));

        // Merged PDF
        $merged = $this->request('GET', '/v1/orders/documents/merged?orderIds=' . $a . ',' . $b . '&typeId=' . $invoice, $cookies);
        static::assertSame(200, $merged->getStatusCode(), (string) $merged->getContent());
        static::assertSame('application/pdf', $merged->headers->get('Content-Type'));
        static::assertStringStartsWith('%PDF', (string) $merged->getContent());
        static::assertSame(404, $this->request('GET', '/v1/orders/documents/merged?orderIds=' . $b . '&typeId=' . $invoice, $cookies)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/orders/documents/merged?orderIds=' . $cancelled . '&typeId=' . $invoice, $cookies)->getStatusCode());
        $response = $this->request('GET', '/v1/orders/documents/merged?orderIds=a&typeId=999999', $cookies);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'orderIds', 'code' => 'required'], ['field' => 'typeId', 'code' => 'option']], $this->decode($response)['errors']);
    }

    public function testCancelledListAndConvert(): void
    {
        $order = $this->insertOrder('A');
        $cancelled = $this->insertOrder('C');
        $this->connection->update('s_order', ['status' => -1], ['id' => $cancelled]);
        // orders from the checkout have no addresses of their own
        $this->connection->delete('s_order_billingaddress', ['orderID' => $cancelled]);
        $this->connection->delete('s_order_shippingaddress', ['orderID' => $cancelled]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $list = $this->decode($this->request('GET', '/v1/orders/cancelled?filter[id]=' . $cancelled, $cookies));
        static::assertSame(1, $list['meta']['total']);
        static::assertSame($cancelled, $list['data'][0]['id']);
        static::assertSame(1, $list['data'][0]['positions']);
        static::assertSame(0, $this->decode($this->request('GET', '/v1/orders/cancelled?filter[id]=' . $order, $cookies))['meta']['total'], 'regular orders are not listed');

        $path = '/v1/orders/cancelled/' . $cancelled . '/convert';
        static::assertSame(403, $this->request('POST', $path, $cookies, [], [])->getStatusCode(), 'without CSRF token');
        static::assertSame(404, $this->request('POST', '/v1/orders/cancelled/' . $order . '/convert', $cookies, $writing, [])->getStatusCode(), 'only cancelled orders');
        $response = $this->request('POST', $path, $cookies, $writing, ['refreshInStock' => 'yes', 'x' => 1]);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'x', 'code' => 'unknown'], ['field' => 'refreshInStock', 'code' => 'type']], $this->decode($response)['errors']);

        $response = $this->request('POST', $path, $cookies, $writing, []);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $result = $this->decode($response);
        static::assertSame($cancelled, $result['id']);
        $row = $this->connection->fetchAssociative('SELECT ordernumber, status FROM s_order WHERE id = ?', [$cancelled]);
        static::assertIsArray($row);
        static::assertSame($result['number'], (string) $row['ordernumber']);
        static::assertSame(1, (int) $row['status']);
        static::assertSame($result['number'], (string) $this->connection->fetchOne('SELECT ordernumber FROM s_order_details WHERE orderID = ?', [$cancelled]));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_billingaddress WHERE orderID = ?', [$cancelled]));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_shippingaddress WHERE orderID = ?', [$cancelled]));
        static::assertSame(404, $this->request('POST', $path, $cookies, $writing, [])->getStatusCode(), 'converted only once');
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
