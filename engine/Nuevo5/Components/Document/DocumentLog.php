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

namespace Nuevo5\Components\Document;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight_Components_Mail;
use League\Flysystem\FilesystemOperator;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Nuevo5\PluginSdk\Internal\OriginStack;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Zend_Mime_Part;

/**
 * Log of each document of an order: who created, sent, downloaded and exported it and when (s_nuevo5_document_log), and
 * the checksums of its files (s_nuevo5_documents), so that a later change is noticed, with the date printed on it.
 *
 * The log has no recipients and no IP addresses. It holds the name of the user as text, so it stays readable after the
 * account was deleted. Nothing in the backends changes or deletes entries; {@see self::cleanUp()} removes them after the
 * period of the basic settings. What is done past the shop (database, file system) is not logged.
 */
final class DocumentLog
{
    public const LOG = 's_nuevo5_document_log';

    public const DOCUMENTS = 's_nuevo5_documents';

    public const CREATED = 'created';

    /**
     * A delivery note was created again and replaced the previous one
     */
    public const RECREATED = 'recreated';

    public const SENT = 'sent';

    public const DOWNLOADED = 'downloaded';

    public const EXPORTED = 'exported';

    public const DELETED = 'deleted';

    /**
     * States of the files compared with the checksums
     */
    public const FILE_OK = 'ok';

    public const FILE_CHANGED = 'changed';

    public const FILE_MISSING = 'missing';

    /**
     * There is no checksum, the document is older than the log
     */
    public const FILE_UNKNOWN = 'unknown';

    /**
     * Association of a mail with the ids of the attached documents, see {@see Enlight_Components_Mail::setAssociation()}
     */
    public const MAIL_ASSOCIATION = 'nuevo5DocumentIds';

    public const RETENTION_SETTING = 'nuevo5DocumentLogYears';

    /**
     * Section 147 (3) AO: 10 years for books, 8 years for vouchers. A shorter period is not accepted.
     */
    public const DEFAULT_YEARS = 10;

    public const MIN_YEARS = 8;

    public function __construct(
        private readonly Connection $connection,
        private readonly FilesystemOperator $privateFiles,
        private readonly OriginStack $origins,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Tells the log which documents are attached to a mail; the entry is written when it has been sent.
     */
    public static function attach(Enlight_Components_Mail $mail, int ...$documentIds): void
    {
        $attached = $mail->getAssociation(self::MAIL_ASSOCIATION);
        $mail->setAssociation(self::MAIL_ASSOCIATION, array_values(array_unique([...(\is_array($attached) ? $attached : []), ...$documentIds])));
    }

    /**
     * Records a document just created, with the checksums of its files as they are stored now. Part of the transaction
     * that creates the document: a document without an entry in the log is not created.
     *
     * @param string $printedDate date on the document (DD.MM.YYYY or YYYY-MM-DD); it can be chosen, s_order_documents
     *                            always has the time of the creation
     */
    public function created(int $documentId, string $hash, bool $again, string $referenceNumber = '', string $printedDate = ''): void
    {
        $reference = $referenceNumber === '' ? false : $this->connection->fetchOne(
            "SELECT invoice.id FROM s_order_documents doc
             INNER JOIN s_order_documents invoice ON invoice.orderID = doc.orderID AND invoice.docID = ?
             INNER JOIN s_core_documents t ON t.id = invoice.type AND t.`key` = 'invoice'
             WHERE doc.id = ? ORDER BY invoice.date DESC, invoice.id DESC LIMIT 1",
            [$referenceNumber, $documentId]
        );
        $this->connection->executeStatement(
            'REPLACE INTO ' . self::DOCUMENTS . ' (document_id, reference_document_id, reference_number, pdf_sha256, xml_sha256, created_at, printed_date) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$documentId, $reference === false ? null : (int) $reference, mb_substr($referenceNumber, 0, 30), $this->checksum(DocumentLock::pdf($hash), $hash), $this->checksum(EInvoiceService::path($hash), $hash), self::now(), self::day($printedDate)]
        );
        if ($this->write($again ? self::RECREATED : self::CREATED, [$documentId]) !== 1) {
            throw new RuntimeException('The document was not saved.');
        }
    }

    /**
     * Adds an entry for each of the documents. An error is logged and does not stop what the user is doing.
     *
     * @param list<int> $documentIds
     */
    public function record(string $action, array $documentIds, string $reference = ''): void
    {
        try {
            $this->write($action, $documentIds, $reference);
        } catch (Throwable $exception) {
            $this->logger->error('The log of the documents could not be written: ' . $exception->getMessage(), ['exception' => $exception, 'action' => $action, 'documents' => $documentIds]);
        }
    }

    /**
     * As {@see self::record()}, but errors are thrown, for a caller with a transaction.
     *
     * @param list<int> $documentIds
     * @param string    $userName    for a run in the background, whose origin has no name
     *
     * @return int number of entries
     */
    public function write(string $action, array $documentIds, string $reference = '', string $userName = ''): int
    {
        $count = 0;
        $origin = $this->origins->current();
        foreach (array_chunk(array_values(array_unique($documentIds)), 1000) as $ids) {
            $count += (int) $this->connection->executeStatement(
                'INSERT INTO ' . self::LOG . ' (document_id, order_id, document_number, type_id, type_name, action, origin, user_name, reference, created_at)
                 SELECT doc.id, doc.orderID, doc.docID, doc.type, COALESCE(t.name, \'\'), ?, ?, ?, ?, ?
                 FROM s_order_documents doc LEFT JOIN s_core_documents t ON t.id = doc.type
                 WHERE doc.id IN (?) ORDER BY doc.id',
                [$action, $origin->kind->value, mb_substr($origin->name !== '' ? $origin->name : $userName, 0, 255), mb_substr($reference, 0, 64), self::now(), $ids],
                [5 => ArrayParameterType::INTEGER]
            );
        }

        return $count;
    }

    /**
     * Called after a mail has been sent. Besides the documents named with {@see self::attach()}, attachments are
     * recognised by their checksum, so mails of plugins are logged as well.
     */
    public function mailSent(Enlight_Components_Mail $mail): void
    {
        try {
            $ids = $mail->getAssociation(self::MAIL_ASSOCIATION);
            $ids = \is_array($ids) ? array_map(intval(...), $ids) : [];
            $checksums = [];
            foreach ($mail->getParts() as $part) {
                if ($part instanceof Zend_Mime_Part && !$part->isStream()) {
                    $checksums[] = hash('sha256', (string) $part->getRawContent());
                }
            }
            if ($checksums !== []) {
                $ids = [...$ids, ...array_map(intval(...), $this->connection->fetchFirstColumn(
                    'SELECT document_id FROM ' . self::DOCUMENTS . ' WHERE pdf_sha256 IN (?)',
                    [$checksums],
                    [ArrayParameterType::STRING]
                ))];
            }
            if ($ids !== []) {
                $this->write(self::SENT, array_values($ids));
            }
        } catch (Throwable $exception) {
            // The mail is on its way; an error here must not look like an error of sending it
            $this->logger->error('Sending a document could not be logged: ' . $exception->getMessage(), ['exception' => $exception]);
        }
    }

    /**
     * Reads what the log says about a document before its row is deleted. The returned function adds the entry and removes
     * the checksums: call it once the row is gone, in the transaction that deletes it. So there is an entry exactly if the
     * document was deleted.
     *
     * @return Closure(): void
     */
    public function deletion(int $documentId): Closure
    {
        $row = $this->connection->fetchAssociative(
            'SELECT doc.orderID, doc.docID, doc.type, COALESCE(t.name, \'\') AS name
             FROM s_order_documents doc LEFT JOIN s_core_documents t ON t.id = doc.type WHERE doc.id = ?',
            [$documentId]
        );

        return function () use ($documentId, $row): void {
            if ($row !== false) {
                $origin = $this->origins->current();
                $this->connection->insert(self::LOG, [
                    'document_id' => $documentId,
                    'order_id' => (int) $row['orderID'],
                    'document_number' => (string) $row['docID'],
                    'type_id' => (int) $row['type'],
                    'type_name' => (string) $row['name'],
                    'action' => self::DELETED,
                    'origin' => $origin->kind->value,
                    'user_name' => mb_substr($origin->name, 0, 255),
                    'reference' => '',
                    'created_at' => self::now(),
                ]);
            }
            $this->connection->delete(self::DOCUMENTS, ['document_id' => $documentId]);
        };
    }

    /**
     * Entries of an order, newest first, also of deleted documents.
     *
     * @return list<array{id: int, documentId: int, number: string, typeId: int, typeName: string, action: string, origin: string, userName: string, reference: string, createdAt: string}>
     */
    public function entries(int $orderId, int $limit = 500): array
    {
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'documentId' => (int) $row['document_id'],
            'number' => (string) $row['document_number'],
            'typeId' => (int) $row['type_id'],
            'typeName' => (string) $row['type_name'],
            'action' => (string) $row['action'],
            'origin' => (string) $row['origin'],
            'userName' => (string) $row['user_name'],
            'reference' => (string) $row['reference'],
            'createdAt' => (string) $row['created_at'],
        ], $this->connection->fetchAllAssociative('SELECT * FROM ' . self::LOG . ' WHERE order_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit), [$orderId]));
    }

    /**
     * Compares the files of the documents of an order with their checksums.
     *
     * @return array<int, string> state (FILE_…) by id of the document
     */
    public function fileStates(int $orderId): array
    {
        $states = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT doc.id, doc.hash, d.pdf_sha256, d.xml_sha256 FROM s_order_documents doc LEFT JOIN ' . self::DOCUMENTS . ' d ON d.document_id = doc.id WHERE doc.orderID = ? ORDER BY doc.id',
            [$orderId]
        ) as $row) {
            $states[(int) $row['id']] = $this->fileState((string) $row['hash'], (string) $row['pdf_sha256'], (string) $row['xml_sha256']);
        }

        return $states;
    }

    /**
     * Compares the files of all documents that have a checksum.
     *
     * @return iterable<array{id: int, orderId: int, number: string, state: string}>
     */
    public function verify(): iterable
    {
        $last = 0;
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT doc.id, doc.orderID, doc.docID, doc.hash, d.pdf_sha256, d.xml_sha256 FROM s_order_documents doc
                 INNER JOIN ' . self::DOCUMENTS . ' d ON d.document_id = doc.id WHERE doc.id > ? ORDER BY doc.id LIMIT 500',
                [$last]
            );
            foreach ($rows as $row) {
                $last = (int) $row['id'];
                yield ['id' => $last, 'orderId' => (int) $row['orderID'], 'number' => (string) $row['docID'], 'state' => $this->fileState((string) $row['hash'], (string) $row['pdf_sha256'], (string) $row['xml_sha256'])];
            }
        } while ($rows !== []);
    }

    /**
     * Deletes entries whose period has ended. It is counted from the end of the calendar year of the entry, as section
     * 147 (4) AO does; 0 = never.
     */
    public function cleanUp(int $years, DateTimeImmutable $today = new DateTimeImmutable('today')): int
    {
        if ($years <= 0) {
            return 0;
        }
        $limit = sprintf('%04d-01-01 00:00:00', (int) $today->format('Y') - max(self::MIN_YEARS, $years));

        return (int) $this->connection->executeStatement('DELETE FROM ' . self::LOG . ' WHERE created_at < ?', [$limit]);
    }

    private function fileState(string $hash, string $pdf, string $xml): string
    {
        if ($hash === '' || !$this->privateFiles->fileExists(DocumentLock::pdf($hash))) {
            return self::FILE_MISSING;
        }
        if ($pdf === '') {
            return self::FILE_UNKNOWN;
        }
        if ($xml !== '' && !$this->privateFiles->fileExists(EInvoiceService::path($hash))) {
            return self::FILE_MISSING;
        }

        return hash_equals($pdf, $this->checksum(DocumentLock::pdf($hash), $hash)) && ($xml === '' || hash_equals($xml, $this->checksum(EInvoiceService::path($hash), $hash)))
            ? self::FILE_OK
            : self::FILE_CHANGED;
    }

    private function checksum(string $path, string $hash): string
    {
        return $hash !== '' && $this->privateFiles->fileExists($path) ? hash('sha256', $this->privateFiles->read($path)) : '';
    }

    /**
     * @return string|null YYYY-MM-DD, null for a text that is no date
     */
    private static function day(string $text): ?string
    {
        $text = trim($text);
        [$year, $month, $day] = match (true) {
            preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $text, $match) === 1 => [(int) $match[3], (int) $match[2], (int) $match[1]],
            preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $match) === 1 => [(int) $match[1], (int) $match[2], (int) $match[3]],
            default => [0, 0, 0],
        };

        return $year > 0 && checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
