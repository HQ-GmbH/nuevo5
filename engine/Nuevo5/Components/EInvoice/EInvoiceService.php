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

namespace Nuevo5\Components\EInvoice;

use ArrayObject;
use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Psr\Log\LoggerInterface;
use Shopware_Components_Document;
use Shopware_Models_Document_Order;
use Throwable;

/**
 * Creates the e-invoice (XRechnung or EN 16931, CII syntax) for invoices and credit notes of the shop
 * (Roadmap R3, section 14 UStG). Called by Shopware_Components_Document::render() after the PDF has been written.
 *
 * The XML is stored next to the PDF in the private file system (documents/<hash>.xml); s_nuevo5_e_invoice records
 * the format or, if the e-invoice could not be created, the reasons, so the backend can show them. Creating the PDF
 * never fails because of the e-invoice.
 *
 * Nothing happens unless the setting "nuevo5EInvoiceActive" is enabled for the shop of the order. By default only
 * customers with a company in the billing address or with a buyer reference (Leitweg-ID) get an e-invoice; the
 * obligation of section 14 (2) UStG applies to supplies to other businesses only.
 */
class EInvoiceService
{
    /**
     * Document types (s_core_documents.key) with an e-invoice
     */
    public const DOCUMENT_TYPES = ['invoice', 'credit'];

    public function __construct(
        private readonly Connection $connection,
        private readonly FilesystemOperator $privateFiles,
        private readonly EInvoiceSettingsReader $settingsReader,
        private readonly OrderInvoiceMapper $mapper,
        private readonly InvoiceChecker $checker,
        private readonly CiiWriter $writer,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function path(string $hash): string
    {
        return sprintf('documents/%s.xml', basename($hash));
    }

    public function createForDocument(Shopware_Components_Document $document): ?EInvoiceResult
    {
        try {
            if ($document->_preview || !\is_string($document->_documentHash) || $document->_documentHash === ''
                || !$document->_order instanceof Shopware_Models_Document_Order) {
                return null;
            }
            $typeKey = (string) (self::toArray($document->_document)['key'] ?? '');
            if (!\in_array($typeKey, self::DOCUMENT_TYPES, true)) {
                return null;
            }

            $orderModel = $document->_order;
            $order = self::toArray($orderModel->__get('order'));
            $settings = $this->settingsReader->forShop((int) ($order['language'] ?? 1));
            if (!$settings->active) {
                return null;
            }

            $billing = self::toArray($orderModel->__get('billing'));
            $customerId = (int) ($order['userID'] ?? 0);
            $buyerReference = trim((string) $this->connection->fetchOne(
                'SELECT nuevo5_buyer_reference FROM s_user_attributes WHERE userID = ?',
                [$customerId]
            ));
            if ($settings->companiesOnly && !OrderInvoiceMapper::isBusinessCustomer($billing, $buyerReference)) {
                return null;
            }

            $config = \is_array($document->_config) ? $document->_config : [];
            $info = [
                'typeKey' => $typeKey,
                'number' => (string) $document->_documentID,
                'date' => (string) ($config['date'] ?? ''),
                'deliveryDate' => (string) ($config['delivery_date'] ?? ''),
                'comment' => (string) ($config['docComment'] ?? ''),
                'shippingIncluded' => (bool) ($config['shippingCostsAsPosition'] ?? false),
                'buyerReference' => $buyerReference,
            ];
            if ($typeKey !== 'invoice') {
                $preceding = $this->connection->fetchAssociative(
                    "SELECT d.docID, d.date FROM s_order_documents d
                     JOIN s_core_documents t ON t.id = d.type AND t.`key` = 'invoice'
                     WHERE d.orderID = ? ORDER BY d.date DESC, d.id DESC LIMIT 1",
                    [(int) ($order['id'] ?? 0)]
                );
                $info['precedingInvoiceNumber'] = (string) ($preceding['docID'] ?? '');
                $info['precedingInvoiceDate'] = (string) ($preceding['date'] ?? '');
            }

            $shipping = $orderModel->__get('shipping');
            $invoice = $this->mapper->map(
                $order,
                array_values(array_map(static fn (mixed $position): array => self::toArray($position), self::toArray($orderModel->__get('positions')))),
                $billing,
                $shipping === null ? null : self::toArray($shipping),
                self::toArray($orderModel->__get('user')),
                $info,
                $settings
            );

            return $this->create($invoice, (int) $document->_documentRowID, (int) ($order['id'] ?? 0), $document->_documentHash);
        } catch (Throwable $exception) {
            $this->logger->error('E-invoice could not be created: ' . $exception->getMessage(), ['exception' => $exception]);
            try {
                $this->record((int) $document->_documentRowID, 0, '', '', EInvoiceResult::STATUS_FAILED, ['Technischer Fehler, siehe Log.']);
            } catch (Throwable) {
                // The error is logged above; the PDF must not fail because of the e-invoice.
            }

            return new EInvoiceResult(EInvoiceResult::STATUS_FAILED, '', ['Technischer Fehler, siehe Log.']);
        }
    }

    /**
     * Checks, writes and stores the e-invoice of one document.
     */
    public function create(Invoice $invoice, int $documentId, int $orderId, string $hash): EInvoiceResult
    {
        $errors = $this->checker->check($invoice);
        if ($errors !== []) {
            $this->logger->warning(sprintf('E-invoice for document %s not created: %s', $invoice->number, implode(' ', $errors)));
            $this->record($documentId, $orderId, $invoice->number, $invoice->format, EInvoiceResult::STATUS_FAILED, $errors);
            if ($this->privateFiles->fileExists(self::path($hash))) {
                $this->privateFiles->delete(self::path($hash));
            }

            return new EInvoiceResult(EInvoiceResult::STATUS_FAILED, $invoice->format, $errors);
        }

        $xml = $this->writer->write($invoice);
        $this->privateFiles->write(self::path($hash), $xml);
        $this->record($documentId, $orderId, $invoice->number, $invoice->format, EInvoiceResult::STATUS_CREATED, []);

        return new EInvoiceResult(EInvoiceResult::STATUS_CREATED, $invoice->format, [], $xml);
    }

    /**
     * Status of the e-invoice of a document, by the hash of the document.
     *
     * @return array{documentId: int, orderId: int, number: string, format: string, status: string, messages: list<string>, file: ?string}|null
     */
    public function findByHash(string $hash): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT e.document_id, d.orderID, e.invoice_number, e.format, e.status, e.messages
             FROM s_order_documents d
             JOIN s_nuevo5_e_invoice e ON e.document_id = d.id
             WHERE d.hash = ?',
            [$hash]
        );
        if ($row === false) {
            return null;
        }
        $messages = json_decode((string) $row['messages'], true);
        $file = self::path($hash);

        return [
            'documentId' => (int) $row['document_id'],
            'orderId' => (int) $row['orderID'],
            'number' => (string) $row['invoice_number'],
            'format' => (string) $row['format'],
            'status' => (string) $row['status'],
            'messages' => \is_array($messages) ? array_values(array_map('strval', $messages)) : [],
            'file' => $row['status'] === EInvoiceResult::STATUS_CREATED && $this->privateFiles->fileExists($file) ? $file : null,
        ];
    }

    /**
     * Removes the e-invoice of a deleted document.
     */
    public function deleteForDocument(int $documentId, string $hash): void
    {
        $this->connection->delete('s_nuevo5_e_invoice', ['document_id' => $documentId]);
        $file = self::path($hash);
        if ($hash !== '' && $this->privateFiles->fileExists($file)) {
            $this->privateFiles->delete($file);
        }
    }

    /**
     * @param list<string> $messages
     */
    private function record(int $documentId, int $orderId, string $number, string $format, string $status, array $messages): void
    {
        if ($documentId <= 0) {
            return;
        }
        $this->connection->executeStatement(
            'INSERT INTO s_nuevo5_e_invoice (document_id, order_id, invoice_number, format, status, messages, created_at)
             VALUES (:documentId, :orderId, :number, :format, :status, :messages, NOW())
             ON DUPLICATE KEY UPDATE order_id = IF(VALUES(order_id) > 0, VALUES(order_id), order_id),
                invoice_number = VALUES(invoice_number), format = VALUES(format), status = VALUES(status),
                messages = VALUES(messages), created_at = VALUES(created_at)',
            [
                'documentId' => $documentId,
                'orderId' => $orderId,
                'number' => mb_substr($number, 0, 255),
                'format' => $format,
                'status' => $status,
                'messages' => json_encode($messages, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
            ]
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function toArray(mixed $value): array
    {
        if ($value instanceof ArrayObject) {
            return $value->getArrayCopy();
        }

        return \is_array($value) ? $value : [];
    }
}
