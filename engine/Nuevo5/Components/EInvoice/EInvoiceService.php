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
use Nuevo5\Components\Document\DocumentPosition;
use Nuevo5\Components\Document\DocumentPositions;
use Psr\Log\LoggerInterface;
use Shopware_Components_Document;
use Shopware_Models_Document_Order;
use Throwable;

/**
 * Creates the e-invoice (XRechnung or EN 16931, CII syntax) for invoices, credit notes and cancellation invoices of the shop
 * (Roadmap R3, section 14 UStG). Called by Shopware_Components_Document::render() after the PDF has been written.
 *
 * The XML is stored next to the PDF in the private file system (documents/<hash>.xml); s_nuevo5_e_invoice records
 * the format or, if the e-invoice could not be created, the reasons, so the backend can show them. Creating the PDF
 * never fails because of the e-invoice.
 *
 * With the setting "nuevo5EInvoiceZugferdPdf" the XML (profile EN 16931) is also embedded into the PDF of the document
 * (ZUGFeRD/Factur-X, PDF/A-3), which replaces the PDF written before. If that fails, the normal PDF and the XML stay;
 * the reason is stored in s_nuevo5_e_invoice (column "pdf" = "failed", "messages").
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
    public const DOCUMENT_TYPES = ['invoice', 'credit', 'cancellation'];

    /**
     * Values of s_nuevo5_e_invoice.pdf: normal PDF, PDF with embedded XML, embedding failed
     */
    public const PDF_PLAIN = '';

    public const PDF_ZUGFERD = 'zugferd';

    public const PDF_FAILED = 'failed';

    public function __construct(
        private readonly Connection $connection,
        private readonly FilesystemOperator $privateFiles,
        private readonly EInvoiceSettingsReader $settingsReader,
        private readonly OrderInvoiceMapper $mapper,
        private readonly InvoiceChecker $checker,
        private readonly CiiWriter $writer,
        private readonly LoggerInterface $logger,
        private readonly ZugferdPdfWriter $zugferdWriter = new ZugferdPdfWriter(),
        // Without the resolver every e-invoice gets SEPA credit transfer (58), as before 20.12.2026
        private readonly ?PaymentMeansResolver $paymentMeansResolver = null,
        private readonly ?DocumentPositions $documentPositions = null,
    ) {
    }

    public static function path(string $hash): string
    {
        return sprintf('documents/%s.xml', basename($hash));
    }

    /**
     * Path of the PDF of a document, as written by Shopware_Components_Document::render()
     */
    public static function pdfPath(string $hash): string
    {
        return sprintf('documents/%s.pdf', basename($hash));
    }

    /**
     * Notice for the PDF of the document if reverse charge (category AE) applies, by the same rules as the e-invoice
     * (OrderInvoiceMapper::usesReverseCharge): the exemption reason of the settings, by default
     * "Steuerschuldnerschaft des Leistungsempfängers" (section 14a (5) UStG). Empty unless the e-invoice is enabled
     * for the shop of the order and the document is an invoice, credit note or cancellation invoice. Assigned to the
     * template as {$Document.nuevo5ReverseChargeNotice} by Shopware_Components_Document::assignValues4x(), also in
     * the preview. Never fails the document.
     */
    public function reverseChargeNotice(Shopware_Components_Document $document): string
    {
        try {
            if (!$document->_order instanceof Shopware_Models_Document_Order
                || !\in_array((string) (self::toArray($document->_document)['key'] ?? ''), self::DOCUMENT_TYPES, true)) {
                return '';
            }
            $order = self::toArray($document->_order->__get('order'));
            $settings = $this->settingsReader->forShop((int) ($order['language'] ?? 1));
            if (!$settings->active || $settings->reasonReverseCharge === '') {
                return '';
            }
            $positions = array_values(array_map(static fn (mixed $position): array => self::toArray($position), self::toArray($document->_order->__get('positions'))));

            $billing = self::withCountry(self::toArray($document->_order->__get('billing')), $document->_order->documentParties()->billingCountry);

            return $this->mapper->usesReverseCharge($order, $positions, $billing, $settings)
                ? $settings->reasonReverseCharge
                : '';
        } catch (Throwable $exception) {
            $this->logger->error('Reverse charge notice could not be determined: ' . $exception->getMessage(), ['exception' => $exception]);

            return '';
        }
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
                'baseCurrency' => (string) $this->connection->fetchOne('SELECT currency FROM s_core_currencies WHERE standard = 1 ORDER BY id LIMIT 1'),
            ];
            $positions = array_values(array_map(static fn (mixed $position): array => self::toArray($position), self::toArray($orderModel->__get('positions'))));
            // What was stored with the document, as for the DATEV export
            $content = $this->documentPositions?->find([(int) $document->_documentRowID])[(int) $document->_documentRowID]['content'] ?? null;
            if ($content !== null && $info['shippingIncluded']) {
                $positions = array_map(static fn (DocumentPosition $position): array => $position->toModel(), $content->positions);
            }
            if ($info['shippingIncluded']) {
                // The positions of the document may be those of its invoice, or a part of them
                $amount = $orderModel->__get(!empty($order['taxfree']) ? 'amountNetto' : 'amount');
                $info['amount'] = is_numeric($amount) ? (float) $amount : 0.0;
            }
            if ($typeKey !== 'invoice') {
                // The invoice that is cancelled or credited ("bid"), otherwise the last invoice of the order
                $bid = trim((string) ($document->_documentBid ?? $config['bid'] ?? ''));
                $preceding = $this->connection->fetchAssociative(
                    "SELECT d.docID, d.date FROM s_order_documents d
                     JOIN s_core_documents t ON t.id = d.type AND t.`key` = 'invoice'
                     WHERE d.orderID = :orderId AND (:bid = '' OR d.docID = :bid) ORDER BY d.date DESC, d.id DESC LIMIT 1",
                    ['orderId' => (int) ($order['id'] ?? 0), 'bid' => $bid]
                );
                $info['precedingInvoiceNumber'] = (string) ($preceding['docID'] ?? '');
                $info['precedingInvoiceDate'] = (string) ($preceding['date'] ?? '');
            }

            if ($this->paymentMeansResolver !== null) {
                $info['paymentMeans'] = $this->paymentMeansResolver->resolve($order, $settings, $typeKey !== 'invoice');
            }

            $shipping = $orderModel->__get('shipping');
            $shipping = $shipping === null ? null : self::toArray($shipping);
            if ($content?->parties !== null) {
                // A cancellation or credit note has the addresses, the countries and the VAT ID of its invoice
                $billing = ['ustid' => $content->parties->vatId] + self::withCountry(($content->parties->billingAddress?->toModel() ?? []) + $billing, $content->parties->billingCountry);
                $shipping = $shipping === null ? null : self::withCountry(($content->parties->shippingAddress?->toModel() ?? []) + $shipping, $content->parties->shippingCountry);
            }
            $invoice = $this->mapper->map(
                $order,
                $positions,
                $billing,
                $shipping,
                self::toArray($orderModel->__get('user')),
                $info,
                $settings
            );

            return $this->create($invoice, (int) $document->_documentRowID, (int) ($order['id'] ?? 0), $document->_documentHash, $settings->zugferdPdf);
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
     * Checks, writes and stores the e-invoice of one document. With $zugferd the XML is embedded into the PDF of the
     * document (only for the format EN 16931; customers with Leitweg-ID get an XRechnung as pure XML).
     */
    public function create(Invoice $invoice, int $documentId, int $orderId, string $hash, bool $zugferd = false): EInvoiceResult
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

        $pdf = self::PDF_PLAIN;
        $messages = [];
        if ($zugferd && $invoice->format === Invoice::FORMAT_EN16931) {
            [$pdf, $messages] = $this->embedIntoPdf($invoice, $hash, $xml);
        }
        $this->record($documentId, $orderId, $invoice->number, $invoice->format, EInvoiceResult::STATUS_CREATED, $messages, $pdf);

        return new EInvoiceResult(EInvoiceResult::STATUS_CREATED, $invoice->format, $messages, $xml, $pdf);
    }

    /**
     * Status of the e-invoice of a document, by the hash of the document.
     *
     * @return array{documentId: int, orderId: int, number: string, format: string, status: string, messages: list<string>, file: ?string, pdf: string}|null
     */
    public function findByHash(string $hash): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT e.document_id, d.orderID, e.invoice_number, e.format, e.status, e.messages, e.pdf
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
            'pdf' => (string) $row['pdf'],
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
     * @param array<mixed> $address
     *
     * @return array<mixed>
     */
    private static function withCountry(array $address, string $iso): array
    {
        return $iso === '' ? $address : ['country' => ['countryiso' => $iso] + self::toArray($address['country'] ?? [])] + $address;
    }

    /**
     * Replaces the PDF of the document by the ZUGFeRD PDF. On errors the PDF stays as it is.
     *
     * @return array{0: string, 1: list<string>} value of the column "pdf" and messages
     */
    private function embedIntoPdf(Invoice $invoice, string $hash, string $xml): array
    {
        try {
            $path = self::pdfPath($hash);
            if (!$this->privateFiles->fileExists($path)) {
                return [self::PDF_FAILED, ['ZUGFeRD-PDF nicht erstellt: Die PDF des Belegs fehlt.']];
            }
            $this->privateFiles->write($path, $this->zugferdWriter->embed($this->privateFiles->read($path), $xml));

            return [self::PDF_ZUGFERD, []];
        } catch (Throwable $exception) {
            $this->logger->warning(sprintf('ZUGFeRD PDF for document %s not created: %s', $invoice->number, $exception->getMessage()), ['exception' => $exception]);

            return [self::PDF_FAILED, ['ZUGFeRD-PDF nicht erstellt, die PDF bleibt ohne eingebettete XML: ' . mb_substr($exception->getMessage(), 0, 500)]];
        }
    }

    /**
     * @param list<string> $messages
     */
    private function record(int $documentId, int $orderId, string $number, string $format, string $status, array $messages, string $pdf = self::PDF_PLAIN): void
    {
        if ($documentId <= 0) {
            return;
        }
        $this->connection->executeStatement(
            'INSERT INTO s_nuevo5_e_invoice (document_id, order_id, invoice_number, format, status, messages, pdf, created_at)
             VALUES (:documentId, :orderId, :number, :format, :status, :messages, :pdf, NOW())
             ON DUPLICATE KEY UPDATE order_id = IF(VALUES(order_id) > 0, VALUES(order_id), order_id),
                invoice_number = VALUES(invoice_number), format = VALUES(format), status = VALUES(status),
                messages = VALUES(messages), pdf = VALUES(pdf), created_at = VALUES(created_at)',
            [
                'documentId' => $documentId,
                'orderId' => $orderId,
                'number' => mb_substr($number, 0, 255),
                'format' => $format,
                'status' => $status,
                'messages' => json_encode($messages, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
                'pdf' => $pdf,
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
