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
use League\Flysystem\FilesystemOperator;
use Nuevo5\Components\Document\DocumentLock;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\Document\DocumentPositions;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware_Components_Document;

/**
 * Two documents with the same number range at the same time, for different orders. Needs a second connection and
 * therefore committed data, so this test cleans up itself instead of running in a transaction.
 */
class DocumentConcurrencyTest extends TestCase
{
    use ContainerTrait;

    private const ORDER_ID = 15;

    private const INVOICE = 1;

    private Connection $connection;

    private string $range = '';

    private int $number = 0;

    private ?Shopware_Components_Document $document = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        static::assertFalse($this->connection->isTransactionActive());
        $this->range = $this->getContainer()->get(DocumentLock::class)->numberRangeOf(self::INVOICE);
        $this->number = (int) $this->connection->fetchOne('SELECT number FROM s_order_number WHERE name = ?', [$this->range]);
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('UPDATE s_order_number SET number = ? WHERE name = ?', [$this->number, $this->range]);
        $id = (int) $this->document?->_documentRowID;
        if ($id > 0) {
            $files = $this->getContainer()->get('shopware.filesystem.private');
            static::assertInstanceOf(FilesystemOperator::class, $files);
            $files->delete(DocumentLock::pdf((string) $this->document?->_documentHash));
            foreach ([DocumentLog::LOG, DocumentLog::DOCUMENTS, DocumentPositions::CONTENTS, DocumentPositions::POSITIONS] as $table) {
                $this->connection->delete($table, ['document_id' => $id]);
            }
            $this->connection->delete('s_order_documents_attributes', ['documentID' => $id]);
            $this->connection->delete('s_order_documents', ['id' => $id]);
        }
        $this->getContainer()->get('models')->clear();
        parent::tearDown();
    }

    /**
     * With innodb_snapshot_isolation, the default of newer versions of MariaDB, a transaction that has read before it
     * waits for the number range fails with error 1020 as soon as the other one has taken its number.
     */
    public function testTwoDocumentsWaitForEachOther(): void
    {
        $isolation = $this->connection->fetchAssociative("SHOW VARIABLES LIKE 'innodb_snapshot_isolation'");
        $options = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($options);
        $other = Db::createPDO($options);
        $other->exec('START TRANSACTION');
        $lock = $other->prepare('SELECT number FROM s_order_number WHERE name = ? FOR UPDATE');
        $lock->execute([$this->range]);
        static::assertSame($this->number, (int) $lock->fetchColumn());
        $lock->closeCursor();
        // query() returns after the first statement; the server goes on with the others while the shop waits
        $running = $other->query('DO 0; DO SLEEP(3); UPDATE s_order_number SET number = number + 1 WHERE name = ' . $other->quote($this->range) . '; COMMIT');
        static::assertNotFalse($running);

        if ($isolation !== false) {
            $this->connection->executeStatement('SET SESSION innodb_snapshot_isolation = 1');
        }
        try {
            $this->document = Shopware_Components_Document::initDocument(self::ORDER_ID, self::INVOICE, [
                'netto' => false,
                'bid' => '',
                'date' => '15.01.2027',
                'delivery_date' => '14.01.2027',
                'shippingCostsAsPosition' => true,
                '_allowMultipleDocuments' => true,
                '_renderer' => 'pdf',
                '_preview' => false,
            ]);
            $this->document->render();
        } finally {
            if ($isolation !== false) {
                $this->connection->executeStatement('SET SESSION innodb_snapshot_isolation = ' . ($isolation['Value'] === 'ON' ? 1 : 0));
            }
            while ($running->nextRowset()) {
            }
        }

        static::assertSame($this->number + 2, (int) $this->document->_documentID, 'the number after the one of the other document');
        static::assertSame($this->number + 2, (int) $this->connection->fetchOne('SELECT number FROM s_order_number WHERE name = ?', [$this->range]));
    }
}
