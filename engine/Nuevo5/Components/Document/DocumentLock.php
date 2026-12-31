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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Nuevo5\Components\Dbal\ShopLock;
use Throwable;

/**
 * The rule for all ways to create, change and delete documents of orders: invoices, credit notes, cancellations and
 * documents of custom types, whose purpose is unknown, are accounting documents. They stay as they were created; they
 * are neither created again nor deleted, and an order that has one is not deleted. Only delivery notes are left out.
 *
 * Used by the document component of the core, both backends, the clean-up of orders and {@see DocumentGuard} (Doctrine).
 */
final class DocumentLock
{
    public const DELIVERY_NOTE = 'delivery_note';

    /**
     * Id of the cancellation in the document component of the core, which checks the id, not the key
     */
    public const CANCELLATION_ID = 4;

    /**
     * Number range of cancellations without an entry in s_core_documents.numbers (created by the migrations 3095 and 3343)
     */
    public const CANCELLATION_NUMBER_RANGE = 'doc_3';

    public const LOCK_PREFIX = 'nuevo5_order_documents_';

    /**
     * How long to wait for another one creating a document for the same order or deleting it
     */
    public const LOCK_SECONDS = 15;

    public function __construct(
        private readonly Connection $connection,
        private readonly FilesystemOperator $privateFiles,
    ) {
    }

    /**
     * @param string|null $key s_core_documents.key, null if the type does not exist any more
     */
    public static function isAccounting(?string $key): bool
    {
        return $key !== self::DELIVERY_NOTE;
    }

    /**
     * Number range of a document type: the column "numbers" of s_core_documents, otherwise "doc_<n>".
     */
    public static function numberRange(int $typeId, string $numbers): string
    {
        if ($numbers !== '') {
            return $numbers;
        }
        if ($typeId === self::CANCELLATION_ID) {
            return self::CANCELLATION_NUMBER_RANGE;
        }

        return 'doc_' . (\in_array($typeId, [1, 2, 3], true) ? $typeId : $typeId + 1);
    }

    /**
     * As {@see self::numberRange()}, with the stored setting of the document type.
     */
    public function numberRangeOf(int $typeId): string
    {
        return self::numberRange($typeId, (string) $this->connection->fetchOne('SELECT numbers FROM s_core_documents WHERE id = ?', [$typeId]));
    }

    /**
     * Locks a number range until the end of the transaction, without taking a number. Has to be the first statement of
     * the transaction that creates a document.
     */
    public function lockNumberRange(string $name): void
    {
        $this->connection->fetchOne('SELECT number FROM s_order_number WHERE name = ? FOR UPDATE', [$name]);
    }

    /**
     * SQL condition: the order has an accounting document.
     *
     * @param literal-string $orderId SQL expression of the id of the order
     */
    public static function hasAccountingDocuments(string $orderId): string
    {
        return 'EXISTS (SELECT 1 FROM s_order_documents kept_document
                 LEFT JOIN s_core_documents kept_type ON kept_type.id = kept_document.type
                 WHERE kept_document.orderID = ' . $orderId . "
                   AND (kept_type.`key` IS NULL OR kept_type.`key` <> '" . self::DELIVERY_NOTE . "'))";
    }

    public static function pdf(string $hash): string
    {
        return sprintf('documents/%s.pdf', basename($hash));
    }

    /**
     * Numbers of the accounting documents of the orders.
     *
     * @param list<int> $orderIds
     *
     * @return list<string>
     */
    public static function numbersOf(Connection $connection, array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        return array_map(strval(...), $connection->fetchFirstColumn(
            'SELECT doc.docID FROM s_order_documents doc
             LEFT JOIN s_core_documents t ON t.id = doc.type
             WHERE doc.orderID IN (?) AND (t.`key` IS NULL OR t.`key` <> ?)
             ORDER BY doc.date, doc.id',
            [$orderIds, self::DELIVERY_NOTE],
            [ArrayParameterType::INTEGER]
        ));
    }

    /**
     * @throws DocumentLockedException
     */
    public function assertDocumentDeletable(int $documentId): void
    {
        $row = $this->connection->fetchAssociative(
            'SELECT doc.docID, t.`key` FROM s_order_documents doc LEFT JOIN s_core_documents t ON t.id = doc.type WHERE doc.id = ?',
            [$documentId]
        );
        if ($row !== false && self::isAccounting($row['key'] === null ? null : (string) $row['key'])) {
            throw new DocumentLockedException(DocumentLockedException::DELETE, [(string) $row['docID']]);
        }
    }

    /**
     * @throws DocumentLockedException
     */
    public function assertOrderDeletable(int $orderId): void
    {
        $numbers = self::numbersOf($this->connection, [$orderId]);
        if ($numbers !== []) {
            throw new DocumentLockedException(DocumentLockedException::DELETE_ORDER, $numbers);
        }
    }

    /**
     * The document that a new one of the same type replaces, or null for a new one. Delivery notes are replaced; an
     * accounting document only if its creation was aborted, that is without a number and without a file.
     *
     * @throws DocumentLockedException if the order has an accounting document of the type
     *
     * @return array{id: int, number: string, hash: string}|null
     */
    public function replaceable(int $orderId, int $typeId): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT doc.id, doc.docID, doc.hash, t.`key` FROM s_order_documents doc
             LEFT JOIN s_core_documents t ON t.id = doc.type
             WHERE doc.orderID = ? AND doc.type = ?
             ORDER BY doc.docID IN (\'\', \'0\'), doc.date DESC, doc.id DESC LIMIT 1',
            [$orderId, $typeId]
        );
        if ($row === false) {
            return null;
        }
        $document = ['id' => (int) $row['id'], 'number' => (string) $row['docID'], 'hash' => (string) $row['hash']];
        if (!self::isAccounting($row['key'] === null ? null : (string) $row['key'])) {
            return $document;
        }
        $hasFile = $document['hash'] !== '' && $this->privateFiles->fileExists(self::pdf($document['hash']));
        if (!$hasFile && \in_array($document['number'], ['', '0'], true)) {
            return $document;
        }

        throw new DocumentLockedException($hasFile ? DocumentLockedException::EXISTS : DocumentLockedException::FILE_MISSING, [$document['number']]);
    }

    /**
     * True if another document uses the same file, as documents copied by hand or by a plugin do.
     */
    public function sharesFile(int $documentId, string $hash): bool
    {
        return $hash !== '' && $this->connection->fetchOne('SELECT 1 FROM s_order_documents WHERE hash = ? AND id <> ? LIMIT 1', [$hash, $documentId]) !== false;
    }

    /**
     * Deletes the file of a deleted document, unless another document still uses it.
     */
    public function deleteFile(string $hash): void
    {
        $file = self::pdf($hash);
        if ($hash !== '' && !$this->sharesFile(0, $hash) && $this->privateFiles->fileExists($file)) {
            $this->privateFiles->delete($file);
        }
    }

    /**
     * Runs $work while no other request creates a document for the same order or deletes the order. Otherwise two could
     * find no document and create one each, or a document could be created for an order that is just being deleted. Check
     * for documents and for the order inside of $work. The lock can be taken again by the same connection.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @throws DocumentBusyException if the other one takes too long
     * @throws Throwable             what $work throws
     *
     * @return T
     */
    public function exclusive(int $orderId, callable $work): mixed
    {
        $name = self::LOCK_PREFIX . $orderId;
        if (!ShopLock::acquire($this->connection, $name, self::LOCK_SECONDS)) {
            throw new DocumentBusyException();
        }
        try {
            return $work();
        } finally {
            ShopLock::release($this->connection, $name);
        }
    }
}
