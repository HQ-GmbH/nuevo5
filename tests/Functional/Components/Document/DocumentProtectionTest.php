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

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Events;
use Enlight_Components_Mail;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Enlight_Event_Handler_Default;
use League\Flysystem\FilesystemOperator;
use Nuevo5\Commands\DocumentsVerifyCommand;
use Nuevo5\Components\Document\DocumentLock;
use Nuevo5\Components\Document\DocumentLockedException;
use Nuevo5\Components\Document\DocumentLog;
use RuntimeException;
use Shopware\Components\Model\Configuration;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Privacy\PrivacyService;
use Shopware\Models\Order\Document\Document;
use Shopware\Models\Order\Order;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Document;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;

/**
 * Accounting documents stay as they were created on every way through the core: document component, classic backend,
 * Doctrine and clean-up. Also their log and checksums. The new backend has its tests in OrderDocumentApiTest.
 */
class DocumentProtectionTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const ORDER_ID = 15;

    private const INVOICE = 1;

    private const DELIVERY_NOTE = 2;

    private const CREDIT = 3;

    private const CANCELLATION = 4;

    private Connection $connection;

    private FilesystemOperator $files;

    /**
     * @var list<string>
     */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $files = $this->getContainer()->get('shopware.filesystem.private');
        static::assertInstanceOf(FilesystemOperator::class, $files);
        $this->files = $files;
        $this->before = $this->storedFiles();
        $this->connection->executeStatement('DELETE FROM s_order_documents WHERE orderID = ?', [self::ORDER_ID]);
    }

    protected function tearDown(): void
    {
        foreach (array_diff($this->storedFiles(), $this->before) as $file) {
            $this->files->delete($file);
        }
        $this->getContainer()->get(ModelManager::class)->clear();
        parent::tearDown();
    }

    public function testAccountingDocumentsAreNotOverwritten(): void
    {
        $this->create(self::INVOICE);
        foreach ([self::INVOICE => DocumentLockedException::EXISTS, self::CREDIT => DocumentLockedException::CORRECTED, self::CANCELLATION => DocumentLockedException::CORRECTED] as $type => $reason) {
            if ($type === self::CANCELLATION) {
                // The credit note covers the whole invoice already
                $this->assertLocked($reason, fn () => $this->create($type));
                static::assertSame(0, $this->documentCount($type));
                continue;
            }
            if ($type !== self::INVOICE) {
                $this->create($type);
            }
            $before = $this->row($type);
            $pdf = $this->files->read(DocumentLock::pdf((string) $before['hash']));
            $range = $this->ranges();
            $this->assertLocked($reason, fn () => $this->create($type, ['date' => '01.02.2027', 'netto' => true]));
            static::assertSame($before, $this->row($type));
            static::assertSame($pdf, $this->files->read(DocumentLock::pdf((string) $before['hash'])));
            static::assertSame($range, $this->ranges(), 'no number is used up');
        }
    }

    public function testAMissingFileIsNotCreatedAgain(): void
    {
        $this->create(self::INVOICE);
        $row = $this->row(self::INVOICE);
        $this->files->delete(DocumentLock::pdf((string) $row['hash']));

        $this->assertLocked(DocumentLockedException::FILE_MISSING, fn () => $this->create(self::INVOICE));

        static::assertFalse($this->files->fileExists(DocumentLock::pdf((string) $row['hash'])));
        static::assertSame($row, $this->row(self::INVOICE));
    }

    public function testDeliveryNotesAreReplacedUnderTheirNumber(): void
    {
        $this->create(self::DELIVERY_NOTE);
        $first = $this->row(self::DELIVERY_NOTE);
        $this->create(self::DELIVERY_NOTE, ['date' => '01.02.2027']);
        $second = $this->row(self::DELIVERY_NOTE);

        static::assertSame([$first['id'], $first['docID']], [$second['id'], $second['docID']]);
        static::assertNotSame($first['hash'], $second['hash'], 'a file of its own');
        static::assertFalse($this->files->fileExists(DocumentLock::pdf((string) $first['hash'])), 'the previous file is removed');
        static::assertTrue($this->files->fileExists(DocumentLock::pdf((string) $second['hash'])));
        static::assertSame(['created', 'recreated'], $this->actions((int) $first['id']));
        static::assertSame('ok', $this->log()->fileStates(self::ORDER_ID)[(int) $first['id']]);
    }

    public function testTheDateOnTheDocumentIsKept(): void
    {
        foreach ([[['date' => '05.02.2020'], '2020-02-05'], [['date' => '31.02.2020'], null], [['date' => ''], date('Y-m-d')]] as [$config, $expected]) {
            $this->create(self::DELIVERY_NOTE, $config);
            $row = $this->row(self::DELIVERY_NOTE);
            static::assertSame($expected, $this->connection->fetchOne('SELECT printed_date FROM ' . DocumentLog::DOCUMENTS . ' WHERE document_id = ?', [$row['id']]));
            static::assertSame(date('Y-m-d'), substr((string) $row['date'], 0, 10), 'The shop stores the day of the creation');
        }
    }

    public function testPluginsCanStillAddDocumentsAndPreview(): void
    {
        $this->create(self::INVOICE);
        $this->create(self::INVOICE, ['_allowMultipleDocuments' => true]);
        static::assertSame(2, $this->documentCount(self::INVOICE));

        $preview = Shopware_Components_Document::initDocument(self::ORDER_ID, self::INVOICE, ['_renderer' => 'html', '_preview' => true, 'date' => '15.01.2027']);
        static::assertNotSame('', $preview->renderHtml());
        static::assertSame(2, $this->documentCount(self::INVOICE));
    }

    public function testAFailureLeavesNothingBehind(): void
    {
        $range = $this->ranges();
        $files = $this->storedFiles();
        $events = $this->getContainer()->get('events');
        static::assertInstanceOf(Enlight_Event_EventManager::class, $events);
        $fail = static function (Enlight_Event_EventArgs $args): never {
            throw new RuntimeException('template error');
        };
        $listener = new Enlight_Event_Handler_Default('Shopware_Components_Document_Render_FilterHtml', $fail);
        $events->registerListener($listener);
        try {
            $this->create(self::INVOICE);
            static::fail('The error of the template should reach the caller.');
        } catch (RuntimeException $exception) {
            static::assertStringContainsString('template error', $exception->getMessage());
        } finally {
            $events->removeListener($listener);
        }
        static::assertSame(0, $this->documentCount(self::INVOICE));
        static::assertSame($range, $this->ranges(), 'no gap in the number range');
        static::assertSame($files, $this->storedFiles());

        $this->create(self::INVOICE);
        static::assertSame(1, $this->documentCount(self::INVOICE));
    }

    public function testADeliveryNoteStaysAsItIsIfReplacingItFails(): void
    {
        $this->create(self::DELIVERY_NOTE);
        $row = $this->row(self::DELIVERY_NOTE);
        $pdf = $this->files->read(DocumentLock::pdf((string) $row['hash']));
        $files = $this->storedFiles();
        $events = $this->getContainer()->get('events');
        static::assertInstanceOf(Enlight_Event_EventManager::class, $events);
        // Without the row the log refuses the document, which is after the new PDF has been written
        $listener = new Enlight_Event_Handler_Default('Shopware_Components_Document_Render_FilterHtml', function () use ($row): void {
            $this->connection->executeStatement('DELETE FROM s_order_documents WHERE id = ?', [$row['id']]);
        });
        $events->registerListener($listener);
        try {
            $this->create(self::DELIVERY_NOTE, ['date' => '01.02.2027']);
            static::fail('The error of the log should reach the caller.');
        } catch (RuntimeException $exception) {
            static::assertStringContainsString('was not saved', $exception->getMessage());
        } finally {
            $events->removeListener($listener);
        }

        static::assertSame($row, $this->row(self::DELIVERY_NOTE));
        static::assertSame($files, $this->storedFiles());
        static::assertSame($pdf, $this->files->read(DocumentLock::pdf((string) $row['hash'])));
        static::assertSame('ok', $this->log()->fileStates(self::ORDER_ID)[(int) $row['id']]);
    }

    public function testAnAbortedDocumentIsFinishedOnce(): void
    {
        $this->connection->insert('s_order_documents', ['date' => '2026-12-01', 'type' => self::INVOICE, 'userID' => 1, 'orderID' => self::ORDER_ID, 'amount' => 1, 'docID' => '', 'hash' => bin2hex(random_bytes(16))]);
        $id = (int) $this->connection->lastInsertId();
        $this->create(self::INVOICE);

        $row = $this->row(self::INVOICE);
        static::assertSame($id, (int) $row['id']);
        static::assertNotSame('', $row['docID']);
        $this->assertLocked(DocumentLockedException::EXISTS, fn () => $this->create(self::INVOICE));
    }

    public function testCancellationHasItsOwnNumberAndNamesTheInvoice(): void
    {
        $this->create(self::INVOICE);
        $invoice = (string) $this->row(self::INVOICE)['docID'];
        $this->connection->executeStatement("REPLACE INTO s_order_number (number, name, `desc`) VALUES (77000, 'n5storno', 'Test')");
        $this->connection->executeStatement("UPDATE s_core_documents SET numbers = 'n5storno' WHERE id = ?", [self::CANCELLATION]);
        $html = '';
        $events = $this->getContainer()->get('events');
        static::assertInstanceOf(Enlight_Event_EventManager::class, $events);
        $read = static function (Enlight_Event_EventArgs $args) use (&$html): void {
            $html = (string) $args->getReturn();
        };
        $listener = new Enlight_Event_Handler_Default('Shopware_Components_Document_Render_FilterHtml', $read);
        $events->registerListener($listener);
        try {
            $this->create(self::CANCELLATION);
        } finally {
            $events->removeListener($listener);
        }

        $row = $this->row(self::CANCELLATION);
        static::assertSame('77001', $row['docID'], 'number range of the operator');
        static::assertStringContainsString('77001', $html);
        static::assertStringContainsString($invoice, $html);
        static::assertSame($invoice, $this->connection->fetchOne('SELECT reference_number FROM ' . DocumentLog::DOCUMENTS . ' WHERE document_id = ?', [$row['id']]));
    }

    public function testClassicBackendKeepsDocumentsAndTheirOrder(): void
    {
        $this->create(self::INVOICE);
        $row = $this->row(self::INVOICE);

        $answer = $this->post('/backend/order/deleteDocument', ['documentId' => $row['id'], 'orderId' => self::ORDER_ID]);
        static::assertFalse($answer['success']);
        static::assertStringContainsString((string) $row['docID'], json_encode($answer, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));

        $answer = $this->post('/backend/order/delete', ['id' => self::ORDER_ID]);
        static::assertFalse($answer['success']);
        static::assertStringContainsString((string) $row['docID'], json_encode($answer, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));

        $answer = $this->post('/backend/order/createDocument', ['orderId' => self::ORDER_ID, 'documentType' => self::INVOICE, 'displayDate' => '2027-02-01T00:00:00', 'deliveryDate' => '2027-02-01T00:00:00', 'preview' => false, 'temp' => 0]);
        static::assertFalse($answer['success']);
        static::assertStringContainsString((string) $row['docID'], json_encode($answer, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));

        static::assertSame($row, $this->row(self::INVOICE));
        static::assertTrue($this->files->fileExists(DocumentLock::pdf((string) $row['hash'])));
        static::assertNotFalse($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ?', [self::ORDER_ID]));
    }

    public function testClassicBatchNamesTheReasonPerOrder(): void
    {
        $order = ['id' => self::ORDER_ID, 'status' => 0, 'cleared' => 17];
        $answer = $this->post('/backend/order/batchProcess', ['orders' => [$order], 'docType' => self::INVOICE, 'mode' => 0, 'autoSend' => 'false'], static function (Enlight_Event_EventArgs $args): never {
            throw new RuntimeException('template error');
        });
        static::assertTrue($answer['success'] ?? null, json_encode($answer, \JSON_THROW_ON_ERROR));
        static::assertSame([false, 'template error'], [$answer['data'][0]['success'], $answer['data'][0]['errorMessage']]);

        $this->create(self::INVOICE);
        $row = $this->row(self::INVOICE);
        $this->files->delete(DocumentLock::pdf((string) $row['hash']));
        foreach ([0, 1] as $mode) {
            $answer = $this->post('/backend/order/batchProcess', ['orders' => [$order], 'docType' => self::INVOICE, 'mode' => $mode, 'autoSend' => 'false']);
            static::assertTrue($answer['success'] ?? null, json_encode($answer, \JSON_THROW_ON_ERROR));
        }
        static::assertSame($row, $this->row(self::INVOICE));
    }

    public function testClassicBackendDeletesDeliveryNotes(): void
    {
        $this->create(self::DELIVERY_NOTE);
        $row = $this->row(self::DELIVERY_NOTE);

        $answer = $this->post('/backend/order/deleteDocument', ['documentId' => $row['id'], 'orderId' => self::ORDER_ID]);

        static::assertTrue($answer['success'], json_encode($answer, \JSON_THROW_ON_ERROR));
        static::assertSame(0, $this->documentCount(self::DELIVERY_NOTE));
        static::assertFalse($this->files->fileExists(DocumentLock::pdf((string) $row['hash'])));
        static::assertSame(['created', 'deleted'], $this->actions((int) $row['id']));
    }

    public function testDoctrineKeepsAccountingDocuments(): void
    {
        $this->create(self::INVOICE);
        $id = (int) $this->row(self::INVOICE)['id'];
        foreach ([
            DocumentLockedException::DELETE => static fn (ModelManager $models) => $models->remove($models->find(Document::class, $id) ?? throw new RuntimeException('document')),
            DocumentLockedException::CHANGE => static fn (ModelManager $models) => ($models->find(Document::class, $id) ?? throw new RuntimeException('document'))->setAmount(0.01),
            DocumentLockedException::DELETE_ORDER => static fn (ModelManager $models) => $models->remove($models->find(Order::class, self::ORDER_ID) ?? throw new RuntimeException('order')),
        ] as $reason => $change) {
            $models = $this->getContainer()->get(ModelManager::class);
            $change($models);
            $this->assertLocked($reason, static fn () => $models->flush());
            $models->clear();
        }
        static::assertSame(1, $this->documentCount(self::INVOICE));
    }

    /**
     * The log and the checksums change only together with the row, whatever fails after it was deleted.
     */
    public function testDoctrineLogsADeletionOnlyIfItSucceeds(): void
    {
        $this->create(self::DELIVERY_NOTE);
        $id = (int) $this->row(self::DELIVERY_NOTE)['id'];
        $models = $this->getContainer()->get(ModelManager::class);
        $events = $models->getEventManager();
        $configuration = $models->getConfiguration();
        static::assertInstanceOf(EventManager::class, $events);
        static::assertInstanceOf(Configuration::class, $configuration);
        $listener = new class() {
            public function postRemove(PostRemoveEventArgs $args): never
            {
                throw new RuntimeException('a later step');
            }
        };
        // An entity manager of its own: the error closes it
        $delete = function () use ($events, $configuration, $id): void {
            $own = ModelManager::createInstance($this->connection, $configuration, $events);
            $own->remove($own->find(Document::class, $id) ?? throw new RuntimeException('document'));
            $own->flush();
        };
        $events->addEventListener([Events::postRemove], $listener);
        try {
            $delete();
            static::fail('The error should reach the caller.');
        } catch (RuntimeException $exception) {
            static::assertSame('a later step', $exception->getMessage());
        } finally {
            $events->removeEventListener([Events::postRemove], $listener);
        }
        static::assertSame(1, $this->documentCount(self::DELIVERY_NOTE));
        static::assertSame(['created'], $this->actions($id));
        static::assertSame('ok', $this->log()->fileStates(self::ORDER_ID)[$id]);

        $delete();
        static::assertSame(0, $this->documentCount(self::DELIVERY_NOTE));
        static::assertSame(['created', 'deleted'], $this->actions($id));
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM ' . DocumentLog::DOCUMENTS . ' WHERE document_id = ?', [$id]));
    }

    public function testCleanUpKeepsOrdersWithDocuments(): void
    {
        $this->create(self::INVOICE);
        $this->connection->executeStatement("UPDATE s_order SET status = -1, ordertime = '2001-01-01 00:00:00' WHERE id = ?", [self::ORDER_ID]);

        $this->getContainer()->get(PrivacyService::class)->cleanupCanceledOrders(1);

        static::assertNotFalse($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ?', [self::ORDER_ID]));
        static::assertSame(1, $this->documentCount(self::INVOICE));
    }

    public function testMailsWithTheFileAreLogged(): void
    {
        $this->create(self::INVOICE);
        $row = $this->row(self::INVOICE);
        $mail = new Enlight_Components_Mail('UTF-8');
        $mail->createAttachment($this->files->read(DocumentLock::pdf((string) $row['hash'])), 'application/pdf');
        $this->log()->mailSent($mail);
        DocumentLog::attach($mail, (int) $row['id']);
        $this->log()->mailSent($mail);
        $this->log()->mailSent(new Enlight_Components_Mail('UTF-8'));

        static::assertSame(['created', 'sent', 'sent'], $this->actions((int) $row['id']), 'once per mail');
    }

    public function testChangedFilesAreNoticed(): void
    {
        $this->create(self::INVOICE);
        $row = $this->row(self::INVOICE);
        static::assertSame('ok', $this->log()->fileStates(self::ORDER_ID)[(int) $row['id']]);

        $this->files->write(DocumentLock::pdf((string) $row['hash']), '%PDF changed');
        static::assertSame('changed', $this->log()->fileStates(self::ORDER_ID)[(int) $row['id']]);
        $command = new DocumentsVerifyCommand();
        $command->setContainer($this->getContainer());
        $tester = new CommandTester($command);
        static::assertSame(1, $tester->execute([]));
        static::assertStringContainsString('changed: document ' . $row['docID'], $tester->getDisplay());

        $this->files->delete(DocumentLock::pdf((string) $row['hash']));
        static::assertSame('missing', $this->log()->fileStates(self::ORDER_ID)[(int) $row['id']]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function create(int $type, array $config = []): void
    {
        Shopware_Components_Document::initDocument(self::ORDER_ID, $type, $config + [
            'netto' => false,
            'bid' => '',
            'date' => '15.01.2027',
            'delivery_date' => '14.01.2027',
            'shippingCostsAsPosition' => true,
            '_renderer' => 'pdf',
            '_preview' => false,
        ])->render();
    }

    private function assertLocked(string $reason, callable $work): void
    {
        try {
            $work();
        } catch (DocumentLockedException $exception) {
            static::assertSame($reason, $exception->reason);

            return;
        }
        static::fail('The document should be locked: ' . $reason);
    }

    /**
     * @param array<string, mixed> $data
     * @param callable|null        $filterHtml listener for the HTML of the document
     *
     * @return array<string, mixed>
     */
    private function post(string $url, array $data, ?callable $filterHtml = null): array
    {
        $this->reset();
        $events = $this->getContainer()->get('events');
        static::assertInstanceOf(Enlight_Event_EventManager::class, $events);
        $listener = $filterHtml === null ? null : new Enlight_Event_Handler_Default('Shopware_Components_Document_Render_FilterHtml', $filterHtml);
        if ($listener !== null) {
            $events->registerListener($listener);
        }
        $auth = $this->getContainer()->get('plugins')->Backend()->Auth();
        $auth->setNoAuth();
        $auth->setNoAcl();
        $this->Request()->setMethod(Request::METHOD_POST);
        $this->Request()->setPost($data);
        try {
            $body = $this->dispatch($url)->getBody();
        } finally {
            if ($listener !== null) {
                $events->removeListener($listener);
            }
        }
        static::assertIsString($body);
        $answer = json_decode($body, true);
        static::assertIsArray($answer, $body);

        return $answer;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $type): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_order_documents WHERE orderID = ? AND type = ?', [self::ORDER_ID, $type]);
        static::assertIsArray($row);

        return $row;
    }

    private function documentCount(int $type): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ? AND type = ?', [self::ORDER_ID, $type]);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function ranges(): array
    {
        return $this->connection->fetchAllKeyValue("SELECT name, number FROM s_order_number WHERE name LIKE 'doc%' ORDER BY name");
    }

    /**
     * @return list<string>
     */
    private function actions(int $documentId): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn('SELECT action FROM ' . DocumentLog::LOG . ' WHERE document_id = ? ORDER BY id', [$documentId]));
    }

    /**
     * @return list<string>
     */
    private function storedFiles(): array
    {
        $files = [];
        foreach ($this->files->listContents('documents') as $file) {
            $files[] = $file->path();
        }
        sort($files);

        return $files;
    }

    private function log(): DocumentLog
    {
        return $this->getContainer()->get(DocumentLog::class);
    }
}
