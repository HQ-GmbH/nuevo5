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
 * Admin API, module "shipping-methods": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'shipping_methods.list' => ['GET /v1/shipping-methods', 'shipping:read'],
    'shipping_methods.schema' => ['GET /v1/shipping-methods/schema', 'shipping:read'],
    'shipping_methods.coverage' => ['GET /v1/shipping-methods/coverage', 'shipping:read'],
    'shipping_methods.test_sql' => ['POST /v1/shipping-methods/test-sql', 'shipping:sql_rule'],
    'shipping_methods.detail' => ['GET /v1/shipping-methods/{id}', 'shipping:read'],
    'shipping_methods.create' => ['POST /v1/shipping-methods', 'shipping:create'],
    'shipping_methods.update' => ['PUT /v1/shipping-methods/{id}', 'shipping:update'],
    'shipping_methods.duplicate' => ['POST /v1/shipping-methods/{id}/duplicate', 'shipping:create'],
    'shipping_methods.order' => ['PUT /v1/shipping-methods/order', 'shipping:update'],
    'shipping_methods.delete' => ['DELETE /v1/shipping-methods/{id}', 'shipping:delete'],
    'shipping_methods.batch_delete' => ['POST /v1/shipping-methods/batch-delete', 'shipping:delete'],
    'holidays.list' => ['GET /v1/holidays', 'shipping:read'],
    'holidays.detail' => ['GET /v1/holidays/{id}', 'shipping:read'],
    'holidays.create' => ['POST /v1/holidays', 'shipping:create'],
    'holidays.update' => ['PUT /v1/holidays/{id}', 'shipping:update'],
    'holidays.delete' => ['DELETE /v1/holidays/{id}', 'shipping:delete'],
];
