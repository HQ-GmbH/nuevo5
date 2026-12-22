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
 * Admin API, module "snippets": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'snippets.options' => ['GET /v1/snippets/options', 'snippet:read'],
    'snippets.schema' => ['GET /v1/snippets/schema', 'snippet:read'],
    'snippets.list' => ['GET /v1/snippets', 'snippet:read'],
    'snippets.namespaces' => ['GET /v1/snippets/namespaces', 'snippet:read'],
    'snippets.variants' => ['GET /v1/snippets/variants', 'snippet:read'],
    'snippets.values' => ['PUT /v1/snippets/values', 'snippet:update'],
    'snippets.create' => ['POST /v1/snippets', 'snippet:create'],
    'snippets.check' => ['POST /v1/snippets/check', 'snippet:read'],
    'snippets.rename' => ['POST /v1/snippets/rename', 'snippet:update'],
    'snippets.delete' => ['POST /v1/snippets/delete', 'snippet:delete'],
    'snippets.namespaces.delete' => ['POST /v1/snippets/namespaces/delete', 'snippet:delete'],
    'snippets.export' => ['GET /v1/snippets/export', 'snippet:read'],
    'snippets.imports.create' => ['POST /v1/snippets/imports', 'snippet:create'],
    'snippets.imports.list' => ['GET /v1/snippets/imports', 'snippet:create'],
    'snippets.imports.detail' => ['GET /v1/snippets/imports/{id}', 'snippet:create'],
    'snippets.imports.rows' => ['GET /v1/snippets/imports/{id}/rows', 'snippet:create'],
    'snippets.imports.start' => ['POST /v1/snippets/imports/{id}/start', 'snippet:create'],
    'snippets.imports.pause' => ['POST /v1/snippets/imports/{id}/pause', 'snippet:create'],
    'snippets.imports.delete' => ['DELETE /v1/snippets/imports/{id}', 'snippet:create'],
];
