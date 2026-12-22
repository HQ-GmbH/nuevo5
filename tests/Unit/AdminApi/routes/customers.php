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
 * Admin API, module "customers": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'customers.list' => ['GET /v1/customers', 'customer:read'],
    'customers.schema' => ['GET /v1/customers/schema', 'customer:read'],
    'customers.filter_options' => ['GET /v1/customers/filter-options', 'customer:read'],
    'customers.delete' => ['DELETE /v1/customers/{id}', 'customer:delete'],
    'customers.delete_many' => ['POST /v1/customers/delete', 'customer:delete'],
    'customers.form_options' => ['GET /v1/customers/form-options', 'customer:read'],
    'customers.detail' => ['GET /v1/customers/{id}', 'customer:detail'],
    'customers.update' => ['PUT /v1/customers/{id}', 'customer:update'],
    'customers.create' => ['POST /v1/customers', 'customer:create'],
    'customers.addresses.list' => ['GET /v1/customers/{id}/addresses', 'customer:detail'],
    'customers.addresses.create' => ['POST /v1/customers/{id}/addresses', 'customer:update'],
    'customers.addresses.update' => ['PUT /v1/customers/{id}/addresses/{addressId}', 'customer:update'],
    'customers.addresses.delete' => ['DELETE /v1/customers/{id}/addresses/{addressId}', 'customer:update'],
    // The order list and the chart also check order/read in the controller
    'customers.orders.list' => ['GET /v1/customers/{id}/orders', 'customer:detail'],
    'customers.orders.chart' => ['GET /v1/customers/{id}/orders/chart', 'customer:detail'],
    'customers.unlock' => ['POST /v1/customers/{id}/unlock', 'customer:update'],
    'customers.convert_guest' => ['POST /v1/customers/{id}/convert-guest', 'customer:update'],
    // The controller also checks widgets/swag-merchant-widget
    'customers.merchant_request' => ['GET /v1/customers/{id}/merchant-request', 'customer:read'],
    'customers.merchant_request.accept' => ['POST /v1/customers/{id}/merchant-request/accept', 'customer:read'],
    'customers.merchant_request.reject' => ['POST /v1/customers/{id}/merchant-request/reject', 'customer:read'],
    'customers.login_as' => ['POST /v1/customers/{id}/login-as', 'customer:perform_order'],
];
