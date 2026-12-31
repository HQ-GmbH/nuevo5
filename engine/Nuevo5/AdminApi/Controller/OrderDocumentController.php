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

namespace Nuevo5\AdminApi\Controller;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Order\OrderDocuments;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Document\DocumentLock;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documents of an order (step C3b6, docs/BACKEND-ARCHITEKTUR.md): the tab "Documents" of the order window of the Ext
 * JS backend (Shopware_Controllers_Backend_Order: createDocument, openPdf, deleteDocument) with the same options.
 *
 * Creating and previewing go through the document component of the core (events Shopware_Models_Order_Document_*
 * and Shopware_Components_Document_* as before). Unlike the Ext JS backend, accounting documents (everything but
 * delivery notes) are neither deleted nor created again over an existing one (GoBD; see OrderDocuments).
 *
 * Privileges of the resource "order" as there: "read" for the options and opening, "update" for creating and the
 * preview, "deleteDocument" for deleting.
 */
final class OrderDocumentController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const IDS = ['id' => '[1-9][0-9]{0,9}', 'documentId' => '[1-9][0-9]{0,9}'];

    private const FIELDS = ['typeId', 'taxFree', 'invoiceNumber', 'displayDate', 'deliveryDate', 'comment', 'voucherId', 'overwrite'];

    public function __construct(
        private readonly Connection $connection,
        private readonly FilesystemOperator $privateFiles,
        private readonly Enlight_Event_EventManager $events,
        private readonly OrderDocuments $documents,
        private readonly OrderLabels $labels,
        private readonly DocumentLock $lock,
        private readonly DocumentLog $log,
        private readonly EInvoiceService $eInvoices,
        private readonly ?ChangeReports $changes = null,
    ) {
    }

    /**
     * Numbers for the document form of an order: per document type the number the next document gets from its number
     * range (only read, nothing reserved; "kept" if the order has such a document already, null if the number range
     * does not exist), and the invoices of the order as choice for the reference of a credit note or
     * cancellation, newest first.
     *
     * @return array{types: list<array{id: int, nextNumber: string|null, kept: bool}>, invoices: list<array{id: int, number: string, date: string}>}
     */
    #[AdminRoute(path: '/orders/{id}/documents/numbers', methods: ['GET'], name: 'orders.documents.numbers', acl: 'order:read', requirements: self::ID)]
    public function numbers(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);

        return [
            'types' => $this->documents->nextNumbers($id),
            'invoices' => $this->documents->invoices($id),
        ];
    }

    /**
     * Log of the documents of an order, newest first: who created, sent, downloaded, exported and deleted a document and
     * when; it goes on after a document or the account of a user was deleted. "files" compares the files of the
     * documents with the checksums stored when they were created: "ok", "changed", "missing", or "unknown" for documents
     * from before the log.
     *
     * "order:read" on purpose, not "log:read": it is part of the order, as the status history with the names of the
     * users (orders.history), and whoever handles the documents has to notice a changed file. "log:read" would open
     * the log of the whole backend as well.
     *
     * @return array{items: list<array<string, int|string>>, files: list<array{documentId: int, state: string}>}
     */
    #[AdminRoute(path: '/orders/{id}/documents/history', methods: ['GET'], name: 'orders.documents.history', acl: 'order:read', requirements: self::ID)]
    public function history(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $labels = $this->labels->forUser($context);
        $states = $this->log->fileStates($id);

        return [
            'items' => array_map(static function (array $entry) use ($labels): array {
                $entry['typeName'] = $labels->name('documents', $entry['typeId'], $entry['typeName']);

                return $entry;
            }, $this->log->entries($id)),
            'files' => array_map(static fn (int $documentId): array => ['documentId' => $documentId, 'state' => $states[$documentId]], array_keys($states)),
        ];
    }

    /**
     * Choices of the document form: document types and the individual vouchers that can be printed on a document,
     * as the stores of the Ext JS backend (getDocumentTypes, getVouchers).
     *
     * @return array{types: list<array{id: int, key: string, name: string, accounting: bool}>, vouchers: list<array{id: int, description: string, code: string, value: float, percental: bool, minimumCharge: float}>}
     */
    #[AdminRoute(path: '/orders/document-options', methods: ['GET'], name: 'orders.document_options', acl: 'order:read')]
    public function options(Request $request, AdminApiContext $context): array
    {
        $labels = $this->labels->forUser($context);

        return [
            'types' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'key' => (string) $row['key'],
                'name' => $labels->name('documents', (int) $row['id'], (string) $row['name']),
                'accounting' => OrderDocuments::isAccounting((string) $row['key']),
            ], $this->connection->fetchAllAssociative('SELECT id, `key`, name FROM s_core_documents ORDER BY id')),
            'vouchers' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'description' => (string) $row['description'],
                'code' => (string) $row['vouchercode'],
                'value' => (float) $row['value'],
                'percental' => (int) $row['percental'] === 1,
                'minimumCharge' => (float) $row['minimumcharge'],
            ], $this->connection->fetchAllAssociative(
                'SELECT v.id, v.description, v.vouchercode, v.value, v.percental, v.minimumcharge
                 FROM s_emarketing_vouchers v
                 WHERE v.modus = 1 AND (v.valid_to >= CURDATE() OR v.valid_to IS NULL)
                   AND EXISTS (SELECT 1 FROM s_emarketing_voucher_codes c WHERE c.voucherID = v.id AND c.userID IS NULL AND c.cashed = 0)
                 ORDER BY v.description, v.id'
            )),
        ];
    }

    /**
     * Creates a document with the options of the document form of the Ext JS backend. 409 if the order has a document
     * of this type already: always for accounting documents ("accounting_document_exists"), for delivery notes unless
     * "overwrite" is true ("document_exists"). The answer has the new document and all documents of the order.
     */
    #[AdminRoute(path: '/orders/{id}/documents', methods: ['POST'], name: 'orders.documents.create', acl: 'order:update', requirements: self::ID)]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->order($request);
        $body = JsonBody::decode($request);
        [$type, $options, $overwrite] = $this->input($body, $id, false);
        $documentId = $this->documents->locked($id, function () use ($request, $id, $type, $options, $overwrite, $context): int {
            // It may have been deleted while this request was waiting
            $this->order($request);
            $this->documents->assertCreatable($id, $type, $overwrite);

            return $this->documents->create($id, $type['id'], $options, $context);
        });

        $items = $this->list($id, $context);
        $created = array_values(array_filter($items, static fn (array $item): bool => $item['id'] === $documentId));

        return ResponseFactory::json(['document' => $created[0] ?? null, 'items' => $items], Response::HTTP_CREATED);
    }

    /**
     * PDF preview with the same options as for creating (query parameters; no voucher, as in the Ext JS backend).
     * Nothing is saved and no number is taken.
     */
    #[AdminRoute(path: '/orders/{id}/documents/preview', methods: ['GET'], name: 'orders.documents.preview', acl: 'order:update', requirements: self::ID, query: ['typeId', 'taxFree', 'invoiceNumber', 'displayDate', 'deliveryDate', 'comment'])]
    public function preview(Request $request, AdminApiContext $context): Response
    {
        $id = $this->order($request);
        $query = [];
        foreach ($request->query->all() as $name => $value) {
            if (!\is_string($value)) {
                throw ProblemException::badRequest(sprintf('"%s" must be a single value.', $name));
            }
            $query[$name] = match ($name) {
                'typeId' => ctype_digit($value) ? (int) $value : $value,
                'taxFree' => \in_array($value, ['1', 'true'], true) ? true : (\in_array($value, ['0', 'false', ''], true) ? false : $value),
                default => $value === '' ? null : $value,
            };
        }
        [$type, $options] = $this->input($query, $id, true);
        $pdf = $this->documents->preview($id, $type['id'], $options, $context);

        return self::pdf($pdf, 'preview.pdf', false);
    }

    /**
     * The PDF file of a document of the order, inline or with "download=1" as attachment. The file name is the
     * document number, filtered by Shopware_Controllers_Order_OpenPdf_FilterName as in the Ext JS backend.
     */
    #[AdminRoute(path: '/orders/{id}/documents/{documentId}/file', methods: ['GET'], name: 'orders.documents.file', acl: 'order:read', requirements: self::IDS, query: ['download'])]
    public function file(Request $request, AdminApiContext $context): Response
    {
        $document = $this->document($request);
        $file = OrderDocuments::file($document['hash']);
        if ($document['hash'] === '' || !$this->privateFiles->fileExists($file)) {
            throw ProblemException::notFound('The file of the document does not exist.');
        }
        $name = $this->events->filter('Shopware_Controllers_Order_OpenPdf_FilterName', $document['docID'], ['data' => [
            'id' => $document['id'],
            'date' => $document['date'],
            'typeId' => $document['type'],
            'customerId' => $document['userID'],
            'orderId' => $document['orderID'],
            'amount' => $document['amount'],
            'documentId' => $document['docID'],
            'hash' => $document['hash'],
        ]]);
        $name = \is_scalar($name) && (string) $name !== '' ? (string) $name : 'document';

        $content = $this->privateFiles->read($file);
        $this->log->record(DocumentLog::DOWNLOADED, [$document['id']]);

        return self::pdf($content, $name . '.pdf', $request->query->getBoolean('download'));
    }

    /**
     * Deletes a delivery note with its file (privilege order/deleteDocument, as in the Ext JS backend). Accounting
     * documents are kept: 409 with code "accounting_document".
     */
    #[AdminRoute(path: '/orders/{id}/documents/{documentId}', methods: ['DELETE'], name: 'orders.documents.delete', acl: 'order:deleteDocument', requirements: self::IDS)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $document = $this->document($request);
        if (OrderDocuments::isAccounting($document['key'])) {
            throw new ProblemException(409, 'Conflict', 'Invoices, credit notes, cancellations and other accounting documents are kept. Create a cancellation or credit note instead.', extensions: [
                'code' => 'accounting_document',
            ]);
        }
        $this->connection->transactional(function () use ($document): void {
            $record = $this->log->deletion($document['id']);
            if ((int) $this->connection->delete('s_order_documents', ['id' => $document['id']]) === 1) {
                $record();
            }
        });
        $this->changes?->updated(ChangedEntity::Order, [(int) $document['orderID']], 'documents');
        $this->lock->deleteFile($document['hash']);
        $this->eInvoices->deleteForDocument($document['id'], $document['hash']);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * PDF answer, inline or as attachment; also used for the merged PDF of the batch ({@see OrderBatchController}).
     */
    public static function pdf(string $content, string $name, bool $download): Response
    {
        $response = ResponseFactory::secure(new Response($content, Response::HTTP_OK, ['Content-Type' => 'application/pdf']));
        $name = str_replace(['/', '\\', '%'], '_', $name);
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?? 'document.pdf';
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition($download ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE, $name, $fallback));
        // The PDF viewers of the browsers do not work with "default-src 'none'"; a PDF runs no scripts of the shop.
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'");

        return $response;
    }

    /**
     * Checks the fields of the document form.
     *
     * @param array<string, mixed> $body
     *
     * @return array{0: array{id: int, key: string, name: string}, 1: array{taxFree: bool, invoiceNumber: ?string, displayDate: ?string, deliveryDate: ?string, comment: ?string, voucherId: ?int, forceTaxCheck: bool}, 2: bool}
     */
    private function input(array $body, int $orderId, bool $preview): array
    {
        $errors = [];
        $allowed = $preview ? array_diff(self::FIELDS, ['voucherId', 'overwrite']) : self::FIELDS;
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, $allowed, true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $typeId = $body['typeId'] ?? null;
        $type = \is_int($typeId) ? $this->documents->type($typeId) : null;
        if ($type === null) {
            $errors[] = ['field' => 'typeId', 'code' => \array_key_exists('typeId', $body) ? 'option' : 'required'];
        }
        foreach (['taxFree', 'overwrite'] as $name) {
            if (\array_key_exists($name, $body) && !\is_bool($body[$name])) {
                $errors[] = ['field' => $name, 'code' => 'type'];
            }
        }
        $invoiceNumber = $body['invoiceNumber'] ?? null;
        if ($invoiceNumber !== null && !\is_string($invoiceNumber)) {
            $errors[] = ['field' => 'invoiceNumber', 'code' => 'type'];
            $invoiceNumber = null;
        } elseif (\is_string($invoiceNumber)) {
            $invoiceNumber = trim($invoiceNumber);
            if (mb_strlen($invoiceNumber) > OrderDocuments::MAX_INVOICE_NUMBER || preg_match('/[\x00-\x1F\x7F]/', $invoiceNumber) === 1) {
                $errors[] = ['field' => 'invoiceNumber', 'code' => 'length'];
            }
            $invoiceNumber = $invoiceNumber === '' ? null : $invoiceNumber;
        }
        // The own number of a document always comes from its number range. "invoiceNumber" is only the reference of a
        // credit note or cancellation ("bid" of the core) and must be an invoice of this order.
        if ($type !== null && $invoiceNumber !== null) {
            if (!OrderDocuments::refersToInvoice($type['key'])) {
                $errors[] = ['field' => 'invoiceNumber', 'code' => 'readOnly'];
            } elseif (!\in_array($invoiceNumber, array_column($this->documents->invoices($orderId), 'number'), true)) {
                $errors[] = ['field' => 'invoiceNumber', 'code' => 'option'];
            }
        }
        // A cancellation names the invoice it cancels. Default: the newest invoice of the order.
        if ($type !== null && $type['key'] === OrderDocuments::CANCELLATION && $invoiceNumber === null) {
            $invoiceNumber = $this->documents->invoiceNumber($orderId);
            if ($invoiceNumber === null) {
                $errors[] = ['field' => 'invoiceNumber', 'code' => 'required'];
            }
        }
        $dates = [];
        foreach (['displayDate', 'deliveryDate'] as $name) {
            $value = $body[$name] ?? null;
            $date = \is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if ($value !== null && ($date === false || $date->format('Y-m-d') !== $value)) {
                $errors[] = ['field' => $name, 'code' => 'date'];
                $value = null;
            }
            $dates[$name] = $value;
        }
        $comment = $body['comment'] ?? null;
        if ($comment !== null && !\is_string($comment)) {
            $errors[] = ['field' => 'comment', 'code' => 'type'];
            $comment = null;
        } elseif (\is_string($comment) && mb_strlen($comment) > OrderDocuments::MAX_COMMENT) {
            $errors[] = ['field' => 'comment', 'code' => 'length'];
        }
        $voucherId = $body['voucherId'] ?? null;
        if ($voucherId !== null && (!\is_int($voucherId) || $this->connection->fetchOne('SELECT id FROM s_emarketing_vouchers WHERE id = ? AND modus = 1', [$voucherId]) === false)) {
            $errors[] = ['field' => 'voucherId', 'code' => 'option'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        \assert($type !== null);

        return [$type, [
            'taxFree' => ($body['taxFree'] ?? false) === true,
            'invoiceNumber' => $invoiceNumber,
            'displayDate' => $dates['displayDate'],
            'deliveryDate' => $dates['deliveryDate'],
            'comment' => \is_string($comment) && trim($comment) !== '' ? $comment : null,
            'voucherId' => \is_int($voucherId) ? $voucherId : null,
            'forceTaxCheck' => false,
        ], ($body['overwrite'] ?? false) === true];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(int $orderId, AdminApiContext $context): array
    {
        $labels = $this->labels->forUser($context);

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
            'accounting' => OrderDocuments::isAccounting($row['type_key'] === null ? null : (string) $row['type_key']),
            'referenceNumber' => (string) ($row['reference_number'] ?? ''),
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

    /**
     * A document of an order of the list, else 404.
     *
     * @return array{id: int, date: string, type: int, key: string|null, userID: int, orderID: int, amount: float, docID: string, hash: string}
     */
    private function document(Request $request): array
    {
        $id = $this->order($request);
        $row = $this->connection->fetchAssociative(
            'SELECT doc.id, doc.date, doc.type, t.`key`, doc.userID, doc.orderID, doc.amount, doc.docID, doc.hash
             FROM s_order_documents doc LEFT JOIN s_core_documents t ON t.id = doc.type
             WHERE doc.id = ? AND doc.orderID = ?',
            [(int) $request->attributes->get('documentId'), $id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown document.');
        }

        return [
            'id' => (int) $row['id'],
            'date' => (string) $row['date'],
            'type' => (int) $row['type'],
            'key' => $row['key'] === null ? null : (string) $row['key'],
            'userID' => (int) $row['userID'],
            'orderID' => (int) $row['orderID'],
            'amount' => (float) $row['amount'],
            'docID' => (string) $row['docID'],
            'hash' => (string) $row['hash'],
        ];
    }

    /**
     * Id of an order of the list (with number, not cancelled), else 404, as in {@see OrderController}.
     */
    private function order(Request $request): int
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ? AND ordernumber IS NOT NULL AND status <> -1', [$id]) === false) {
            throw ProblemException::notFound('Unknown order.');
        }

        return $id;
    }
}
