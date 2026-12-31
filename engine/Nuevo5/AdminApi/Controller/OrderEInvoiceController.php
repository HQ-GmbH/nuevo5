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

use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * E-invoice of a document of an order (Roadmap R3, Nuevo5\Components\EInvoice): status and download of the XML.
 * The e-invoice is created together with the PDF of an invoice, credit note or cancellation invoice, if enabled in
 * the settings.
 */
final class OrderEInvoiceController
{
    private const IDS = ['id' => '[1-9][0-9]{0,9}', 'documentId' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly EInvoiceService $eInvoices,
        private readonly FilesystemOperator $privateFiles,
        private readonly DocumentLog $log,
    ) {
    }

    /**
     * Status of the e-invoice: created (with format) or failed (with the reasons).
     *
     * @return array{status: string, format: string, number: string, messages: list<string>, downloadable: bool, pdf: string}
     */
    #[AdminRoute(path: '/orders/{id}/documents/{documentId}/e-invoice', methods: ['GET'], name: 'orders.documents.e_invoice', acl: 'order:read', requirements: self::IDS)]
    public function status(Request $request, AdminApiContext $context): array
    {
        $eInvoice = $this->find($request);

        return [
            'status' => $eInvoice['status'],
            'format' => $eInvoice['format'],
            'number' => $eInvoice['number'],
            'messages' => $eInvoice['messages'],
            'downloadable' => $eInvoice['file'] !== null,
            'pdf' => $eInvoice['pdf'],
        ];
    }

    /**
     * The XML file of the e-invoice.
     */
    #[AdminRoute(path: '/orders/{id}/documents/{documentId}/e-invoice/xml', methods: ['GET'], name: 'orders.documents.e_invoice_xml', acl: 'order:read', requirements: self::IDS)]
    public function download(Request $request, AdminApiContext $context): Response
    {
        $eInvoice = $this->find($request);
        if ($eInvoice['file'] === null) {
            throw ProblemException::notFound('The e-invoice could not be created: ' . implode(' ', $eInvoice['messages']));
        }
        $fileName = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', sprintf('%s-%s.xml', $eInvoice['format'], $eInvoice['number']));

        $content = $this->privateFiles->read($eInvoice['file']);
        $this->log->record(DocumentLog::DOWNLOADED, [$eInvoice['documentId']], 'xml');

        return new Response($content, Response::HTTP_OK, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array{documentId: int, orderId: int, number: string, format: string, status: string, messages: list<string>, file: ?string, pdf: string}
     */
    private function find(Request $request): array
    {
        $hash = $this->connection->fetchOne(
            'SELECT hash FROM s_order_documents WHERE id = ? AND orderID = ?',
            [(int) $request->attributes->get('documentId'), (int) $request->attributes->get('id')]
        );
        $eInvoice = \is_string($hash) && $hash !== '' ? $this->eInvoices->findByHash($hash) : null;
        if ($eInvoice === null) {
            throw ProblemException::notFound('No e-invoice for this document.');
        }

        return $eInvoice;
    }
}
