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
 * Admin API, module "product-exports": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'product_exports.list' => ['GET /v1/product-exports', 'productfeed:read'],
    'product_exports.schema' => ['GET /v1/product-exports/schema', 'productfeed:read'],
    'product_exports.detail' => ['GET /v1/product-exports/{id}', 'productfeed:read'],
    'product_exports.create' => ['POST /v1/product-exports', 'productfeed:create'],
    'product_exports.update' => ['PUT /v1/product-exports/{id}', 'productfeed:update'],
    'product_exports.duplicate' => ['POST /v1/product-exports/{id}/duplicate', 'productfeed:create'],
    'product_exports.renew_key' => ['POST /v1/product-exports/{id}/renew-key', 'productfeed:update'],
    'product_exports.delete' => ['DELETE /v1/product-exports/{id}', 'productfeed:delete'],
    'product_exports.generate' => ['POST /v1/product-exports/{id}/runs', 'productfeed:generate'],
    'product_exports.cancel' => ['POST /v1/product-exports/{id}/runs/{runId}/cancel', 'productfeed:generate'],
    'product_exports.preview' => ['POST /v1/product-exports/{id}/preview', 'productfeed:read'],
    'product_exports.preview_new' => ['POST /v1/product-exports/preview', 'productfeed:create'],
    'product_exports.test_sql' => ['POST /v1/product-exports/test-sql', 'productfeed:sqli'],
];
