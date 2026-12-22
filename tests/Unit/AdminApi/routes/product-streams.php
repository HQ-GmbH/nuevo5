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
 * Admin API, module "product-streams": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'product_streams.list' => ['GET /v1/product-streams', 'productstream:read'],
    'product_streams.schema' => ['GET /v1/product-streams/schema', 'productstream:read'],
    'product_streams.form_options' => ['GET /v1/product-streams/form-options', 'productstream:read'],
    'product_streams.preview' => ['POST /v1/product-streams/preview', 'productstream:read'],
    'product_streams.create' => ['POST /v1/product-streams', 'productstream:create'],
    'product_streams.detail' => ['GET /v1/product-streams/{id}', 'productstream:read'],
    'product_streams.update' => ['PUT /v1/product-streams/{id}', 'productstream:update'],
    'product_streams.delete' => ['DELETE /v1/product-streams/{id}', 'productstream:delete'],
    'product_streams.duplicate' => ['POST /v1/product-streams/{id}/duplicate', 'productstream:create'],
    'product_streams.products' => ['GET /v1/product-streams/{id}/products', 'productstream:read'],
    'product_streams.products.schema' => ['GET /v1/product-streams/{id}/products/schema', 'productstream:read'],
    'product_streams.products.add' => ['POST /v1/product-streams/{id}/products', 'productstream:update'],
    'product_streams.products.remove' => ['DELETE /v1/product-streams/{id}/products/{articleId}', 'productstream:update'],
];
