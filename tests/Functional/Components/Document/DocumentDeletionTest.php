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
use Nuevo5\Components\Document\DocumentLog;
use PDO;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * Deleting documents and orders while another request works on the same ones. Needs a second connection and therefore
 * committed data, so this test cleans up itself instead of running in a transaction.
 */
class DocumentDeletionTest extends ControllerTestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;

    private const DELIVERY_NOTE = 2;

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
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE id = 15');
        static::assertIsArray($order);
        unset($order['id']);
        $order['ordernumber'] = 'n5d' . bin2hex(random_bytes(4));
        $columns = array_map($this->connection->quoteIdentifier(...), array_keys($order));
        $this->connection->insert('s_order', array_combine($columns, $order));
        $this->orderId = (int) $this->connection->lastInsertId();
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DELETE FROM ' . DocumentLog::DOCUMENTS . ' WHERE document_id IN (SELECT id FROM s_order_documents WHERE orderID = ?)', [$this->orderId]);
        $this->connection->delete(DocumentLog::LOG, ['order_id' => $this->orderId]);
        $this->connection->delete('s_order_documents', ['orderID' => $this->orderId]);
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
