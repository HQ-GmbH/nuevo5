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

/*
 * Admin API, module "orders": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'orders.list' => ['GET /v1/orders', 'order:read'],
    'orders.schema' => ['GET /v1/orders/schema', 'order:read'],
    'orders.filter_options' => ['GET /v1/orders/filter-options', 'order:read'],
    'orders.positions' => ['GET /v1/orders/{id}/positions', 'order:read'],
    'orders.documents' => ['GET /v1/orders/{id}/documents', 'order:read'],
    'orders.delete' => ['DELETE /v1/orders/{id}', 'order:delete'],
    'orders.detail' => ['GET /v1/orders/{id}', 'order:read'],
    'orders.update' => ['PUT /v1/orders/{id}', 'order:update'],
    'orders.history' => ['GET /v1/orders/{id}/history', 'order:read'],
    'orders.mail_templates' => ['GET /v1/orders/mail-templates', 'order:read'],
    'orders.form_options' => ['GET /v1/orders/form-options', 'order:read'],
    'orders.status' => ['PUT /v1/orders/{id}/status', 'order:update'],
    'orders.mail_draft' => ['GET /v1/orders/{id}/mail', 'order:update'],
    'orders.mail_send' => ['POST /v1/orders/{id}/mail', 'order:update'],
    'orders.position_options' => ['GET /v1/orders/position-options', 'order:read'],
    'orders.product_search' => ['GET /v1/orders/{id}/product-search', 'order:update'],
    'orders.batch' => ['POST /v1/orders/batch', 'order:update'],
    'orders.batch.runs' => ['GET /v1/orders/batch/runs', 'order:read'],
    'orders.batch.runs.create' => ['POST /v1/orders/batch/runs', 'order:update'],
    'orders.batch.runs.detail' => ['GET /v1/orders/batch/runs/{id}', 'order:read'],
    'orders.batch.runs.items' => ['GET /v1/orders/batch/runs/{id}/items', 'order:read'],
    'orders.batch.runs.pause' => ['POST /v1/orders/batch/runs/{id}/pause', 'order:update'],
    'orders.batch.runs.resume' => ['POST /v1/orders/batch/runs/{id}/resume', 'order:update'],
    'orders.batch.runs.cancel' => ['POST /v1/orders/batch/runs/{id}/cancel', 'order:update'],
    'orders.batch.runs.mail_state' => ['PUT /v1/orders/batch/runs/{id}/orders/{orderId}/mail-state', 'order:update'],
    'orders.batch.runs.merged' => ['GET /v1/orders/batch/runs/{id}/merged', 'order:read'],
    'orders.batch.runs.delete' => ['DELETE /v1/orders/batch/runs/{id}', 'order:update'],
    'orders.documents.merged' => ['GET /v1/orders/documents/merged', 'order:read'],
    'orders.document_options' => ['GET /v1/orders/document-options', 'order:read'],
    'orders.documents.create' => ['POST /v1/orders/{id}/documents', 'order:update'],
    'orders.documents.preview' => ['GET /v1/orders/{id}/documents/preview', 'order:update'],
    'orders.documents.numbers' => ['GET /v1/orders/{id}/documents/numbers', 'order:read'],
    'orders.documents.history' => ['GET /v1/orders/{id}/documents/history', 'order:read'],
    'orders.corrections' => ['GET /v1/orders/{id}/corrections', 'order:read'],
    'orders.corrections.proposal' => ['POST /v1/orders/{id}/corrections/proposal', 'order:update'],
    'orders.corrections.preview' => ['POST /v1/orders/{id}/corrections/preview', 'order:update'],
    'orders.corrections.create' => ['POST /v1/orders/{id}/corrections', 'order:update'],
    'orders.documents.file' => ['GET /v1/orders/{id}/documents/{documentId}/file', 'order:read'],
    'orders.documents.delete' => ['DELETE /v1/orders/{id}/documents/{documentId}', 'order:deleteDocument'],
    'orders.positions.create' => ['POST /v1/orders/{id}/positions', 'order:update'],
    'orders.positions.update' => ['PUT /v1/orders/{id}/positions/{positionId}', 'order:update'],
    'orders.positions.delete' => ['POST /v1/orders/{id}/positions/delete', 'order:update'],
    'orders.withdrawals' => ['GET /v1/orders/{id}/withdrawals', 'order:read'],
    'orders.withdrawals.update' => ['PUT /v1/orders/{id}/withdrawals/{withdrawalId}', 'order:update'],
    'orders.withdrawals.unassign' => ['POST /v1/orders/{id}/withdrawals/{withdrawalId}/unassign', 'order:update'],
    'orders.unassigned_withdrawals.schema' => ['GET /v1/orders/withdrawals/schema', 'order:read'],
    'orders.unassigned_withdrawals.list' => ['GET /v1/orders/withdrawals', 'order:read'],
    'orders.unassigned_withdrawals.update' => ['PUT /v1/orders/withdrawals/{id}', 'order:update'],
    'orders.unassigned_withdrawals.suggestions' => ['GET /v1/orders/withdrawals/{id}/suggestions', 'order:read'],
    'orders.unassigned_withdrawals.assign' => ['POST /v1/orders/withdrawals/{id}/assign', 'order:update'],
    'orders.documents.e_invoice' => ['GET /v1/orders/{id}/documents/{documentId}/e-invoice', 'order:read'],
    'orders.documents.e_invoice_xml' => ['GET /v1/orders/{id}/documents/{documentId}/e-invoice/xml', 'order:read'],
];
