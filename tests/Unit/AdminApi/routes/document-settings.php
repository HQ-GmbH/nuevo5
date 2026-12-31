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
 * Admin API, module "document-settings": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'document_types.list' => ['GET /v1/document-types', 'config:read'],
    'document_types.options' => ['GET /v1/document-types/options', 'config:read'],
    'document_types.create' => ['POST /v1/document-types', 'config:create'],
    'document_types.logo_text' => ['GET /v1/document-types/logo-text/{shopId}', 'config:read'],
    'document_types.update_logo_text' => ['PUT /v1/document-types/logo-text/{shopId}', 'config:update'],
    'document_types.detail' => ['GET /v1/document-types/{id}', 'config:read'],
    'document_types.update' => ['PUT /v1/document-types/{id}', 'config:update'],
    'document_types.delete' => ['DELETE /v1/document-types/{id}', 'config:delete'],
    'document_types.copy_elements' => ['POST /v1/document-types/{id}/copy-elements', 'config:update'],
    'document_types.preview' => ['GET /v1/document-types/{id}/preview', 'config:read'],
    'document_types.preview_draft' => ['POST /v1/document-types/{id}/preview', 'config:update'],
    'document_types.preview_pdf' => ['GET /v1/document-types/{id}/preview-pdf', 'config:read'],
    'document_types.preview_pdf_draft' => ['POST /v1/document-types/{id}/preview-pdf', 'config:update'],
];
