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

namespace Nuevo5\AdminApi\Order;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Document\CorrectionException;
use Nuevo5\Components\Document\DocumentBusyException;
use Nuevo5\Components\Document\DocumentCorrections;
use Nuevo5\Components\Document\DocumentLock;
use Nuevo5\Components\Document\DocumentLockedException;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\Document\InvoiceBalances;
use setasign\Fpdi\Fpdi;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Document;
use Shopware_Components_Snippet_Manager;

/**
 * Documents of orders (steps C3b6 and C3b7, docs/BACKEND-ARCHITEKTUR.md): creating, previewing and merging through
 * the document component of the core (Shopware_Components_Document), with the options of the order module of the
 * Ext JS backend (Shopware_Controllers_Backend_Order::createDocument and mergeDocuments).
 *
 * Accounting documents: every document type other than the delivery note counts as one (invoice, credit note,
 * cancellation and custom types, whose purpose is unknown), as when deleting orders. They are kept as created
 * (GoBD): neither deleted nor created again over an existing one. The rule is in {@see DocumentLock} and also applies
 * to the core; only delivery notes are created again under the same number.
 */
final class OrderDocuments
{
    public const DELIVERY_NOTE = DocumentLock::DELIVERY_NOTE;

    public const INVOICE = 'invoice';

    public const CANCELLATION = 'cancellation';

    public const CREDIT = 'credit';

    /**
     * Length of s_order_documents.docID.
     */
    public const MAX_INVOICE_NUMBER = 30;

    public const MAX_COMMENT = 5000;

    public function __construct(
        private readonly Connection $connection,
        private readonly FilesystemOperator $privateFiles,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly DocumentLock $lock,
        private readonly DocumentLog $log,
        private readonly InvoiceBalances $balances,
    ) {
    }

    public static function isAccounting(?string $key): bool
    {
        return DocumentLock::isAccounting($key);
    }

    /**
     * True if documents of the type refer to an invoice of the order ("bid" of the core): the credit note (optional) and
     * the cancellation. The own number of a document always comes from its number range, never from the form.
     */
    public static function refersToInvoice(string $key): bool
    {
        return $key === self::CREDIT || $key === self::CANCELLATION;
    }

    /**
     * True for the cancellation: those created before 31.12.2026 without the e-invoice have the number of the invoice.
     * New ones have a number of their own.
     */
    public static function sharesInvoiceNumber(int $typeId): bool
    {
        return $typeId === DocumentLock::CANCELLATION_ID;
    }

    /**
     * Invoices of an order, newest first: the choice for the reference of a credit note or cancellation.
     *
     * @return list<array{id: int, number: string, date: string}>
     */
    public function invoices(int $orderId): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'number' => (string) $row['docID'], 'date' => (string) $row['date']],
            $this->connection->fetchAllAssociative(
                "SELECT doc.id, doc.docID, doc.date FROM s_order_documents doc INNER JOIN s_core_documents t ON t.id = doc.type
                 WHERE doc.orderID = ? AND t.`key` = ? AND doc.docID <> '' AND doc.docID <> '0'
                 ORDER BY doc.date DESC, doc.id DESC",
                [$orderId, self::INVOICE]
            )
        );
    }

    /**
     * Number each document type would get for the order, only read from the number ranges (s_order_number), as the
     * document component of the core assigns it: "number + 1" of the range of the type. Nothing is reserved, so
     * another document created meanwhile can take it. A type the order already has keeps the number of that
     * document ("kept"); credit notes and cancellations can follow for what is left of the invoice, each with a number of
     * its own. "nextNumber" is null if the number range does not exist.
     *
     * @return list<array{id: int, nextNumber: string|null, kept: bool}>
     */
    public function nextNumbers(int $orderId): array
    {
        /** @var array<string, string> $ranges */
        $ranges = $this->connection->fetchAllKeyValue('SELECT name, number FROM s_order_number');
        /** @var array<string, string> $existing */
        $existing = $this->connection->fetchAllKeyValue(
            'SELECT type, docID FROM s_order_documents WHERE orderID = ? ORDER BY date ASC, id ASC',
            [$orderId]
        );
        $next = static fn (string $range): ?string => isset($ranges[$range]) && is_numeric($ranges[$range]) ? (string) ((int) $ranges[$range] + 1) : null;

        $result = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, `key`, numbers FROM s_core_documents ORDER BY id') as $row) {
            $id = (int) $row['id'];
            if (isset($existing[(string) $id]) && !self::refersToInvoice((string) $row['key'])) {
                $result[] = ['id' => $id, 'nextNumber' => (string) $existing[(string) $id], 'kept' => true];
                continue;
            }
            $result[] = ['id' => $id, 'nextNumber' => $next(DocumentLock::numberRange($id, (string) ($row['numbers'] ?? ''))), 'kept' => false];
        }

        return $result;
    }

    /**
     * Documents of an order, newest first. "accounting" marks the documents that are kept (everything but delivery notes);
     * "referenceNumber" is the invoice that a credit note or cancellation refers to, empty for documents from before the
     * log of the documents; "openAmount" is what can still be cancelled or credited of an invoice, null for the other types
     * and if it is not known.
     *
     * @param OrderLabels $labels for the user
     *
     * @return list<array{id: int, date: string, type: array{id: int, key: string|null, name: string}, number: string, amount: float, accounting: bool, referenceNumber: string, openAmount: float|null}>
     */
    public function list(int $orderId, OrderLabels $labels): array
    {
        $open = OrderCorrections::openAmounts($this->balances, $orderId);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'date' => (string) $row['date'],
            'type' => [
                'id' => (int) $row['type'],
                'key' => $row['type_key'] === null ? null : (string) $row['type_key'],
                'name' => $labels->name('documents', (int) $row['type'], (string) ($row['type_name'] ?? $row['type'])),
            ],
            'number' => (string) $row['docID'],
            'amount' => round((float) $row['amount'], 2),
            'accounting' => self::isAccounting($row['type_key'] === null ? null : (string) $row['type_key']),
            'referenceNumber' => (string) ($row['reference_number'] ?? ''),
            'openAmount' => $open[(int) $row['id']] ?? null,
        ], $this->connection->fetchAllAssociative(
            'SELECT doc.id, doc.date, doc.type, t.`key` AS type_key, t.name AS type_name, doc.docID, doc.amount, document_meta.reference_number
             FROM s_order_documents doc
             LEFT JOIN s_core_documents t ON t.id = doc.type
             LEFT JOIN s_nuevo5_documents document_meta ON document_meta.document_id = doc.id
             WHERE doc.orderID = ?
             ORDER BY doc.date DESC, doc.id DESC',
            [$orderId]
        ));
    }

    public static function file(string $hash): string
    {
        return DocumentLock::pdf($hash);
    }

    /**
     * Document type by id, null if unknown.
     *
     * @return array{id: int, key: string, name: string}|null
     */
    public function type(int $typeId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT id, `key`, name FROM s_core_documents WHERE id = ?', [$typeId]);
        if ($row === false) {
            return null;
        }

        return ['id' => (int) $row['id'], 'key' => (string) $row['key'], 'name' => (string) $row['name']];
    }

    /**
     * Documents of an order of one type, newest first.
     *
     * @return list<array{id: int, number: string, hash: string}>
     */
    public function existing(int $orderId, int $typeId): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'number' => (string) $row['docID'], 'hash' => (string) $row['hash']],
            $this->connection->fetchAllAssociative('SELECT id, docID, hash FROM s_order_documents WHERE orderID = ? AND type = ? ORDER BY date DESC, id DESC', [$orderId, $typeId])
        );
    }

    /**
     * The document of the type that the mail of a batch gets: the one just created, otherwise the newest. If an order has
     * several credit notes or cancellations already, nobody can say which one is meant, so there is none.
     *
     * @param list<array{id: int, number: string, hash: string}> $documents newest first
     *
     * @return array{id: int, number: string, hash: string}|null
     */
    public static function attachment(array $documents, string $key, ?int $createdId): ?array
    {
        return $createdId === null && self::refersToInvoice($key) && \count($documents) > 1 ? null : $documents[0] ?? null;
    }

    /**
     * Number of the newest invoice of an order, the reference of a cancellation; null without invoice.
     */
    public function invoiceNumber(int $orderId): ?string
    {
        $number = $this->connection->fetchOne(
            'SELECT doc.docID FROM s_order_documents doc INNER JOIN s_core_documents t ON t.id = doc.type
             WHERE doc.orderID = ? AND t.`key` = ? ORDER BY doc.date DESC, doc.id DESC LIMIT 1',
            [$orderId, self::INVOICE]
        );

        return \is_string($number) && $number !== '' && $number !== '0' ? $number : null;
    }

    /**
     * Refuses to create a document over an existing one: always for accounting documents (409 with code
     * "accounting_document_exists"), for delivery notes unless $overwrite (409 with code "document_exists").
     *
     * @param array{id: int, key: string, name: string} $type
     */
    public function assertCreatable(int $orderId, array $type, bool $overwrite): void
    {
        $existing = $this->existing($orderId, $type['id']);
        if ($existing === []) {
            return;
        }
        $numbers = array_column($existing, 'number');
        if (self::isAccounting($type['key'])) {
            try {
                // Its creation was aborted, it has neither a number nor a file
                if ($this->lock->replaceable($orderId, $type['id']) !== null) {
                    return;
                }
            } catch (DocumentLockedException) {
            }
            throw self::refused($numbers, self::refersToInvoice($type['key']));
        }
        if (!$overwrite) {
            throw new ProblemException(409, 'Conflict', 'The order already has a document of this type. Send "overwrite": true to create it again.', extensions: [
                'code' => 'document_exists',
                'documents' => $numbers,
            ]);
        }
    }

    /**
     * Runs $work (checking for existing documents and creating one, or deleting the order) while no other request and no
     * run in the background does so for the same order, see {@see DocumentLock::exclusive()}. 409 with code "order_busy"
     * if the other one takes longer than {@see DocumentLock::LOCK_SECONDS}.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function locked(int $orderId, callable $work): mixed
    {
        try {
            return $this->lock->exclusive($orderId, $work);
        } catch (DocumentBusyException $exception) {
            throw new ProblemException(409, 'Conflict', 'Another request is creating a document for this order or deleting it. Try again in a moment.', extensions: ['code' => 'order_busy'], previous: $exception);
        }
    }

    /**
     * Creates the document through the core and returns the id of its row in s_order_documents.
     *
     * @param array{taxFree: bool, invoiceNumber: ?string, displayDate: ?string, deliveryDate: ?string, comment: ?string, voucherId: ?int, forceTaxCheck: bool, selection?: array<string, mixed>} $options
     */
    public function create(int $orderId, int $typeId, array $options, AdminApiContext $context): int
    {
        try {
            $document = Shopware_Components_Document::initDocument($orderId, $typeId, $this->config($typeId, $options, false));
            $document->render();

            return (int) $document->_documentRowID;
        } catch (DocumentLockedException $exception) {
            // The type was checked before, see assertCreatable(); but the invoice may have another correction
            throw self::refused($exception->numbers, $exception->reason === DocumentLockedException::CORRECTED);
        } catch (CorrectionException $exception) {
            throw OrderCorrections::problem($exception);
        } finally {
            $this->restoreLocale($context);
        }
    }

    /**
     * PDF of a document that is not saved: no number is taken, no row and no file are written, no voucher is used.
     *
     * @param array{taxFree: bool, invoiceNumber: ?string, displayDate: ?string, deliveryDate: ?string, comment: ?string, voucherId: ?int, forceTaxCheck: bool, selection?: array<string, mixed>} $options
     */
    public function preview(int $orderId, int $typeId, array $options, AdminApiContext $context): string
    {
        // as the Ext JS backend: no voucher in the preview, because getVoucher() assigns a code to the customer
        $options['voucherId'] = null;
        try {
            $document = Shopware_Components_Document::initDocument($orderId, $typeId, $this->config($typeId, $options, true));

            return $document->renderPdf($document->renderHtml());
        } catch (CorrectionException $exception) {
            throw OrderCorrections::problem($exception);
        } finally {
            $this->restoreLocale($context);
        }
    }

    /**
     * One PDF of the documents of one type of the given orders, in the order of the ids, as mergeDocumentsAction of
     * the Ext JS backend. Null if none of the orders has such a document with a file.
     *
     * @param list<int> $orderIds
     */
    public function merge(array $orderIds, int $typeId): ?string
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, orderID, hash FROM s_order_documents WHERE orderID IN (?) AND type = ? ORDER BY date, id',
            [$orderIds, $typeId],
            [ArrayParameterType::INTEGER, ParameterType::INTEGER]
        );
        $byOrder = [];
        foreach ($rows as $row) {
            $byOrder[(int) $row['orderID']][(int) $row['id']] = (string) $row['hash'];
        }

        $pdf = new Fpdi();
        $pages = 0;
        $merged = [];
        foreach ($orderIds as $orderId) {
            foreach ($byOrder[$orderId] ?? [] as $documentId => $hash) {
                $file = self::file($hash);
                if ($hash === '' || !$this->privateFiles->fileExists($file)) {
                    continue;
                }
                $stream = fopen('php://temp', 'r+b');
                if (!\is_resource($stream)) {
                    continue;
                }
                fwrite($stream, $this->privateFiles->read($file));
                rewind($stream);
                $merged[] = $documentId;
                $count = $pdf->setSourceFile($stream);
                for ($page = 1; $page <= $count; ++$page) {
                    $template = $pdf->importPage($page);
                    $size = $pdf->getTemplateSize($template);
                    if (!\is_array($size)) {
                        continue;
                    }
                    $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $pdf->useTemplate($template);
                    ++$pages;
                }
            }
        }

        if ($pages === 0) {
            return null;
        }
        $content = $pdf->Output('S');
        $this->log->record(DocumentLog::DOWNLOADED, $merged);

        return $content;
    }

    /**
     * The document component registers the shop of the order (locale of the snippets); later names of the answer
     * are in the language of the user again, as the batch of the Ext JS backend does.
     */
    public function restoreLocale(AdminApiContext $context): void
    {
        $locale = $context->getIdentity()->locale ?? null;
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
            $this->snippets->resetShop();
        }
    }

    /**
     * Configuration for Shopware_Components_Document::initDocument, as createDocument of the Ext JS backend.
     *
     * @param array{taxFree: bool, invoiceNumber: ?string, displayDate: ?string, deliveryDate: ?string, comment: ?string, voucherId: ?int, forceTaxCheck: bool, selection?: array<string, mixed>} $options
     *
     * @return array<string, mixed>
     */
    private function config(int $typeId, array $options, bool $preview): array
    {
        $date = static fn (?string $value): ?string => $value === null ? null : (DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null)?->format('d.m.Y');

        return [
            'netto' => $options['taxFree'],
            'bid' => $options['invoiceNumber'],
            'voucher' => $options['voucherId'],
            'date' => $date($options['displayDate']),
            'delivery_date' => $date($options['deliveryDate']),
            // as the Ext JS backend: no shipping costs on the delivery note (type 2)
            'shippingCostsAsPosition' => $typeId !== 2,
            '_renderer' => 'pdf',
            '_preview' => $preview,
            // The templates print the comment as HTML; it is plain text here, so line breaks stay and no markup gets in.
            'docComment' => $options['comment'] === null ? null : nl2br(htmlspecialchars($options['comment'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false),
            'forceTaxCheck' => $options['forceTaxCheck'],
        ] + (isset($options['selection']) ? [DocumentCorrections::SELECTION => $options['selection']] : []);
    }

    /**
     * @param list<string> $numbers
     */
    private static function refused(array $numbers, bool $corrected = false): ProblemException
    {
        $detail = $corrected
            ? 'The invoice already has a cancellation or credit note. Further ones over what is left: POST /orders/{id}/corrections.'
            : 'The order already has an accounting document of this type; it is kept as created. Create a cancellation or credit note instead.';

        return new ProblemException(409, 'Conflict', $detail, extensions: [
            'code' => 'accounting_document_exists',
            'documents' => $numbers,
        ]);
    }
}
