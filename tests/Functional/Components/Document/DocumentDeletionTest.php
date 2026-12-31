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

namespace Shopware\Tests\Functional\Components\Document;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Document\DocumentLock;
use Nuevo5\Components\Document\DocumentLog;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware_Components_Auth;
use Shopware_Components_Document;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deleting documents and orders while another request works on the same ones. Needs a second connection and therefore
 * committed data, so this test cleans up itself instead of running in a transaction.
 */
class DocumentDeletionTest extends ControllerTestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;

    private const INVOICE = 1;

    private const DELIVERY_NOTE = 2;

    /**
     * Order of the demo data that is copied
     */
    private const SOURCE = 15;

    private const ADDRESSES = ['s_order_billingaddress', 's_order_shippingaddress'];

    private Connection $connection;

    private PDO $other;

    private int $orderId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        static::assertFalse($this->connection->isTransactionActive());
        $options = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($options);
        $this->other = Db::createPDO($options);
        $this->orderId = $this->copyRow('s_order', 'id', ['ordernumber' => 'n5d' . bin2hex(random_bytes(4))]);
        foreach (self::ADDRESSES as $table) {
            $this->copyRow($table, 'orderID', ['orderID' => $this->orderId]);
        }
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DELETE FROM ' . DocumentLog::DOCUMENTS . ' WHERE document_id IN (SELECT id FROM s_order_documents WHERE orderID = ?)', [$this->orderId]);
        $this->connection->delete(DocumentLog::LOG, ['order_id' => $this->orderId]);
        $this->connection->delete('s_order_documents', ['orderID' => $this->orderId]);
        foreach (self::ADDRESSES as $table) {
            $this->connection->delete($table, ['orderID' => $this->orderId]);
        }
        $this->connection->delete('s_order', ['id' => $this->orderId]);
        $this->getContainer()->get('models')->clear();
        $this->getContainer()->get('backendsession')->clear();
        $this->getContainer()->reset('acl');
        $this->getContainer()->reset('auth');
        parent::tearDown();
    }

    public function testClassicBackendLogsADeletionOnlyIfItSucceeds(): void
    {
        $id = $this->insertDocument(self::DELIVERY_NOTE);
        $this->connection->insert(DocumentLog::DOCUMENTS, ['document_id' => $id, 'created_at' => '2027-01-15 12:00:00']);
        $timeout = (int) $this->connection->fetchOne('SELECT @@SESSION.innodb_lock_wait_timeout');
        $this->other->beginTransaction();
        $this->other->query('SELECT id FROM s_order_documents WHERE id = ' . $id . ' FOR UPDATE')->fetchAll();
        $this->connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $answer = $this->callBackend('order/deleteDocument', ['documentId' => $id, 'orderId' => $this->orderId]);
        } finally {
            $this->connection->executeStatement('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
            $this->other->rollBack();
        }
        static::assertFalse($answer['success']);
        static::assertSame([], $this->actions());
        static::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM ' . DocumentLog::DOCUMENTS . ' WHERE document_id = ?', [$id]));
        static::assertSame([$id], $this->documents());

        $answer = $this->callBackend('order/deleteDocument', ['documentId' => $id, 'orderId' => $this->orderId]);
        static::assertTrue($answer['success'], json_encode($answer, \JSON_THROW_ON_ERROR));
        static::assertSame(['deleted'], $this->actions());
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM ' . DocumentLog::DOCUMENTS . ' WHERE document_id = ?', [$id]));
        static::assertSame([], $this->documents());
    }

    /**
     * The other connection has the lock of the order and creates an invoice, as Shopware_Components_Document does.
     */
    #[DataProvider('backends')]
    public function testDeletingAnOrderWaitsForItsDocument(bool $classic): void
    {
        $running = $this->otherHoldsTheLock(
            'INSERT INTO s_order_documents (`date`, `type`, userID, orderID, amount, docID, hash) VALUES (NOW(), ' . self::INVOICE . ', 1, ' . $this->orderId . ", 1, 'n5rival', 'n5rival')"
        );
        try {
            if ($classic) {
                $answer = $this->callBackend('order/delete', ['id' => $this->orderId]);
                static::assertFalse($answer['success']);
                static::assertStringContainsString('n5rival', (string) $answer['message']);
            } else {
                $response = $this->deleteThroughTheApi();
                static::assertSame(409, $response->getStatusCode(), (string) $response->getContent());
                static::assertStringContainsString('"accounting_documents"', (string) $response->getContent());
                static::assertStringContainsString('n5rival', (string) $response->getContent());
            }
        } finally {
            while ($running->nextRowset()) {
            }
        }
        static::assertCount(1, $this->documents());
        static::assertNotFalse($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ?', [$this->orderId]), 'the invoice keeps its order');

        // The lock is free again
        $this->connection->delete('s_order_documents', ['orderID' => $this->orderId]);
        if ($classic) {
            static::assertTrue($this->callBackend('order/delete', ['id' => $this->orderId])['success']);
        } else {
            static::assertSame(204, $this->deleteThroughTheApi()->getStatusCode());
        }
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ?', [$this->orderId]));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function backends(): iterable
    {
        yield 'classic backend' => [true];
        yield 'new backend' => [false];
    }

    public function testADocumentIsNotCreatedForAnOrderThatWasDeletedMeanwhile(): void
    {
        $range = $this->getContainer()->get(DocumentLock::class)->numberRangeOf(self::INVOICE);
        $number = $this->connection->fetchOne('SELECT number FROM s_order_number WHERE name = ?', [$range]);
        $document = Shopware_Components_Document::initDocument($this->orderId, self::INVOICE, [
            'netto' => false,
            'bid' => '',
            'date' => '15.01.2027',
            'delivery_date' => '14.01.2027',
            'shippingCostsAsPosition' => true,
            '_renderer' => 'pdf',
            '_preview' => false,
        ]);
        $running = $this->otherHoldsTheLock('DELETE FROM s_order WHERE id = ' . $this->orderId);
        try {
            $document->render();
            static::fail('The order does not exist any more.');
        } catch (RuntimeException $exception) {
            static::assertStringContainsString('Die Bestellung gibt es nicht mehr', $exception->getMessage());
        } finally {
            while ($running->nextRowset()) {
            }
        }
        static::assertSame([], $this->documents());
        static::assertSame($number, $this->connection->fetchOne('SELECT number FROM s_order_number WHERE name = ?', [$range]), 'no number is used up');
    }

    /**
     * Takes the lock of the order, runs the statement two seconds later and gives the lock back.
     */
    private function otherHoldsTheLock(string $statement): PDOStatement
    {
        $name = \sprintf(ShopLock::NAME, $this->other->quote(DocumentLock::LOCK_PREFIX . $this->orderId));
        static::assertSame(1, (int) $this->other->query('SELECT GET_LOCK(' . $name . ', 0)')->fetchColumn());
        // query() returns after the first statement; the server goes on with the others while the shop waits
        $running = $this->other->query('DO 0; DO SLEEP(2); ' . $statement . '; DO RELEASE_LOCK(' . $name . ')');
        static::assertInstanceOf(PDOStatement::class, $running);

        return $running;
    }

    private function deleteThroughTheApi(): Response
    {
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        $container->reset('acl');
        Shopware_Components_Auth::resetInstance();
        $handler = $container->get(AdminApiHandler::class);
        $send = static fn (string $method, string $path, array $cookies = [], array $server = [], ?string $body = null): Response => $handler->handle(
            Request::create('/admin-api' . $path, $method, [], $cookies, [], $server + ['CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost'], $body)
        );
        $login = $send('POST', '/v1/auth/login', body: json_encode(['username' => 'demo', 'password' => 'demo'], \JSON_THROW_ON_ERROR));
        static::assertSame(200, $login->getStatusCode(), (string) $login->getContent());
        $cookies = [BackendSessionManager::SESSION_NAME => str_pad($container->get('backendsession')->getId(), 26, '0')];
        $me = json_decode((string) $send('GET', '/v1/me', $cookies)->getContent(), true);
        static::assertIsArray($me);

        return $send('DELETE', '/v1/orders/' . $this->orderId, $cookies, ['HTTP_X_CSRF_TOKEN' => (string) $me['csrfToken']]);
    }

    /**
     * @param array<string, int|string> $changes
     */
    private function copyRow(string $table, string $column, array $changes): int
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE ' . $column . ' = ?', [self::SOURCE]);
        static::assertIsArray($row);
        unset($row['id']);
        $row = $changes + $row;
        $this->connection->executeStatement(
            'INSERT INTO ' . $table . ' (' . implode(', ', array_map($this->connection->quoteIdentifier(...), array_keys($row))) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')',
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }

    private function insertDocument(int $type): int
    {
        $this->connection->insert('s_order_documents', ['date' => '2027-01-15', 'type' => $type, 'userID' => 1, 'orderID' => $this->orderId, 'amount' => 1, 'docID' => 'n5' . $type, 'hash' => bin2hex(random_bytes(16))]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return list<int>
     */
    private function documents(): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_order_documents WHERE orderID = ? ORDER BY id', [$this->orderId]));
    }

    /**
     * @return list<string>
     */
    private function actions(): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn('SELECT action FROM ' . DocumentLog::LOG . ' WHERE order_id = ? ORDER BY id', [$this->orderId]));
    }
}
