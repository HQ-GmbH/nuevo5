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
 * Documents of orders (step C3b6) through the Admin API (docs/admin-api/orders.md): creating with the core, preview,
 * file, deleting; accounting documents are kept (GoBD).
 */
class OrderDocumentApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private FilesystemOperator $files;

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
        $this->files = $container->get('shopware.filesystem.private');
        $this->marker = 'n5d' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        // the rows go with the transaction, the files written by the tests are removed here
        foreach ($this->connection->fetchFirstColumn('SELECT doc.hash FROM s_order_documents doc INNER JOIN s_order o ON o.id = doc.orderID WHERE o.ordernumber LIKE ?', [$this->marker . '%']) as $hash) {
            $file = sprintf('documents/%s.pdf', basename((string) $hash));
            if ((string) $hash !== '' && $this->files->fileExists($file)) {
                $this->files->delete($file);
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

    public function testOptionsCreateFileAndDelete(): void
    {
        $id = $this->insertOrder('A');
        $other = $this->insertOrder('B');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $path = '/v1/orders/' . $id . '/documents';
        $invoice = $this->typeId('invoice');
        $deliveryNote = $this->typeId('delivery_note');

        $options = $this->decode($this->request('GET', '/v1/orders/document-options', $cookies));
        $types = array_column($options['types'], null, 'key');
        static::assertTrue($types['invoice']['accounting']);
        static::assertTrue($types['cancellation']['accounting']);
        static::assertFalse($types['delivery_note']['accounting']);
        static::assertIsArray($options['vouchers']);

        // Numbers of the form: read from the number range, nothing reserved; no invoices yet
        $numbers = $this->decode($this->request('GET', $path . '/numbers', $cookies));
        $next = array_column($numbers['types'], null, 'id');
        $range = (int) $this->connection->fetchOne("SELECT number FROM s_order_number WHERE name = 'doc_0'");
        static::assertSame((string) ($range + 1), $next[$invoice]['nextNumber']);
        static::assertFalse($next[$invoice]['kept']);
        static::assertSame((string) ((int) $this->connection->fetchOne("SELECT number FROM s_order_number WHERE name = 'doc_3'") + 1), $next[$this->typeId('cancellation')]['nextNumber'], 'also without the e-invoice');
        static::assertSame([], $numbers['invoices']);
        static::assertSame($numbers, $this->decode($this->request('GET', $path . '/numbers', $cookies)));
        static::assertSame(404, $this->request('GET', '/v1/orders/999999999/documents/numbers', $cookies)->getStatusCode());

        // Validation
        static::assertSame(403, $this->request('POST', $path, $cookies, [], ['typeId' => $deliveryNote])->getStatusCode(), 'without CSRF token');
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => 999999, 'displayDate' => '2026-02-30', 'taxFree' => 'yes', 'hash' => 'x', 'invoiceNumber' => str_repeat('1', 31)]);
        static::assertSame(422, $response->getStatusCode());
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'typeId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'displayDate', 'code' => 'date'], $errors);
        static::assertContains(['field' => 'taxFree', 'code' => 'type'], $errors);
        static::assertContains(['field' => 'hash', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'invoiceNumber', 'code' => 'length'], $errors);
        // a cancellation needs the number of the invoice it cancels; the order has none yet
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $this->typeId('cancellation')]);
        static::assertSame([['field' => 'invoiceNumber', 'code' => 'required']], $this->decode($response)['errors']);

        // Preview: a PDF, nothing saved
        $preview = $this->request('GET', $path . '/preview?typeId=' . $invoice . '&taxFree=0&comment=' . urlencode('<b>Hallo</b>'), $cookies);
        static::assertSame(200, $preview->getStatusCode(), (string) $preview->getContent());
        static::assertSame('application/pdf', $preview->headers->get('Content-Type'));
        static::assertStringStartsWith('%PDF', (string) $preview->getContent());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ?', [$id]));
        // Options that only apply to creating are not parameters of the preview
        $unknown = $this->request('GET', $path . '/preview?typeId=' . $invoice . '&overwrite=1', $cookies);
        static::assertSame(400, $unknown->getStatusCode());
        static::assertSame(['overwrite'], $this->decode($unknown)['unknownParameters']);

        // Delivery note: created through the core, file stored
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $deliveryNote, 'displayDate' => '2026-12-18', 'deliveryDate' => '2026-12-20', 'comment' => "Zeile 1\nZeile 2"]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $created = $this->decode($response);
        $note = $created['document'];
        static::assertSame($deliveryNote, $note['type']['id']);
        static::assertSame('delivery_note', $note['type']['key']);
        static::assertFalse($note['accounting']);
        static::assertNotSame('', $note['number']);
        static::assertSame([$note['id']], array_column($created['items'], 'id'));
        $file = $this->request('GET', $path . '/' . $note['id'] . '/file', $cookies);
        static::assertSame(200, $file->getStatusCode(), (string) $file->getContent());
        static::assertStringStartsWith('%PDF', (string) $file->getContent());
        static::assertStringStartsWith('inline;', (string) $file->headers->get('Content-Disposition'));
        static::assertStringStartsWith('attachment;', (string) $this->request('GET', $path . '/' . $note['id'] . '/file?download=1', $cookies)->headers->get('Content-Disposition'));
        // only through its own order
        static::assertSame(404, $this->request('GET', '/v1/orders/' . $other . '/documents/' . $note['id'] . '/file', $cookies)->getStatusCode());

        // Creating it again needs "overwrite"; the number stays
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $deliveryNote]);
        static::assertSame(409, $response->getStatusCode());
        static::assertSame('document_exists', $this->decode($response)['code']);
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $deliveryNote, 'overwrite' => true]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame($note['number'], $this->decode($response)['document']['number']);

        // Invoice: the number comes from the number range; a number given for it is refused, also in the preview
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $invoice, 'invoiceNumber' => '4711']);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'invoiceNumber', 'code' => 'readOnly']], $this->decode($response)['errors']);
        static::assertSame(422, $this->request('GET', $path . '/preview?typeId=' . $invoice . '&invoiceNumber=4711', $cookies)->getStatusCode());
        $expected = array_column($this->decode($this->request('GET', $path . '/numbers', $cookies))['types'], null, 'id')[$invoice]['nextNumber'];
        // kept as created (GoBD), also with "overwrite"
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $invoice, 'taxFree' => false]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $invoiceDocument = $this->decode($response)['document'];
        static::assertTrue($invoiceDocument['accounting']);
        static::assertSame($expected, $invoiceDocument['number']);
        $numbers = $this->decode($this->request('GET', $path . '/numbers', $cookies));
        static::assertSame([$invoiceDocument['number']], array_column($numbers['invoices'], 'number'));
        static::assertSame(['id' => $invoice, 'nextNumber' => $invoiceDocument['number'], 'kept' => true], array_column($numbers['types'], null, 'id')[$invoice]);
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $invoice, 'overwrite' => true]);
        static::assertSame(409, $response->getStatusCode());
        $problem = $this->decode($response);
        static::assertSame('accounting_document_exists', $problem['code']);
        static::assertSame([$invoiceDocument['number']], $problem['documents']);

        // The reference of a credit note or cancellation must be an invoice of this order
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $this->typeId('credit'), 'invoiceNumber' => 'X-1']);
        static::assertSame([['field' => 'invoiceNumber', 'code' => 'option']], $this->decode($response)['errors']);
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $this->typeId('cancellation'), 'invoiceNumber' => 'X-1']);
        static::assertSame([['field' => 'invoiceNumber', 'code' => 'option']], $this->decode($response)['errors']);
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $deliveryNote, 'overwrite' => true, 'invoiceNumber' => $invoiceDocument['number']]);
        static::assertSame([['field' => 'invoiceNumber', 'code' => 'readOnly']], $this->decode($response)['errors']);
        // The cancellation has a number of its own and names the invoice
        $expected = array_column($numbers['types'], null, 'id')[$this->typeId('cancellation')]['nextNumber'];
        $response = $this->request('POST', $path, $cookies, $writing, ['typeId' => $this->typeId('cancellation')]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $cancellation = $this->decode($response)['document'];
        static::assertSame([$expected, $invoiceDocument['number']], [$cancellation['number'], $cancellation['referenceNumber']]);
        static::assertSame('', $invoiceDocument['referenceNumber']);

        // Deleting: accounting documents are kept, delivery notes go with their file
        $response = $this->request('DELETE', $path . '/' . $invoiceDocument['id'], $cookies, $writing);
        static::assertSame(409, $response->getStatusCode());
        static::assertSame('accounting_document', $this->decode($response)['code']);
        static::assertSame(404, $this->request('DELETE', '/v1/orders/' . $other . '/documents/' . $note['id'], $cookies, $writing)->getStatusCode());
        $hash = (string) $this->connection->fetchOne('SELECT hash FROM s_order_documents WHERE id = ?', [$note['id']]);
        static::assertTrue($this->files->fileExists('documents/' . $hash . '.pdf'));
        static::assertSame(204, $this->request('DELETE', $path . '/' . $note['id'], $cookies, $writing)->getStatusCode());
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_order_documents WHERE id = ?', [$note['id']]));
        static::assertFalse($this->files->fileExists('documents/' . $hash . '.pdf'));

        $list = $this->decode($this->request('GET', $path, $cookies))['items'];
        $keys = array_column(array_column($list, 'type'), 'key');
        sort($keys);
        static::assertSame(['cancellation', 'invoice'], $keys);

        // Log: newest first, the deleted delivery note stays in it; files compared with their checksums
        $this->request('GET', $path . '/' . $invoiceDocument['id'] . '/file', $cookies);
        $invoiceHash = (string) $this->connection->fetchOne('SELECT hash FROM s_order_documents WHERE id = ?', [$invoiceDocument['id']]);
        $this->files->write('documents/' . $invoiceHash . '.pdf', '%PDF changed');
        $history = $this->decode($this->request('GET', $path . '/history', $cookies));
        static::assertSame([$invoiceDocument['id'], 'downloaded', 'user'], [$history['items'][0]['documentId'], $history['items'][0]['action'], $history['items'][0]['origin']]);
        static::assertNotSame('', $history['items'][0]['userName']);
        static::assertSame([[$note['number'], 'deleted']], array_values(array_map(static fn (array $item): array => [$item['number'], $item['action']], array_filter($history['items'], static fn (array $item): bool => $item['action'] === 'deleted'))));
        $states = array_column($history['files'], 'state', 'documentId');
        static::assertSame(['changed', 'ok'], [$states[$invoiceDocument['id']], $states[$cancellation['id']]]);
        static::assertArrayNotHasKey($note['id'], $states);
        static::assertSame(404, $this->request('GET', '/v1/orders/999999999/documents/history', $cookies)->getStatusCode());
        static::assertSame(401, $this->request('GET', $path . '/history', [])->getStatusCode());
    }

    private function typeId(string $key): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_core_documents WHERE `key` = ?', [$key]);
    }

    /**
     * A copy of the first order of the test shop with its addresses and first position, marked for the search.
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
