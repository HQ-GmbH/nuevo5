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
 * Admin API, module "customer-streams": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'customer_streams.list' => ['GET /v1/customer-streams', 'customerstream:read'],
    'customer_streams.schema' => ['GET /v1/customer-streams/schema', 'customerstream:read'],
    'customer_streams.form_options' => ['GET /v1/customer-streams/form-options', 'customerstream:read'],
    'customer_streams.detail' => ['GET /v1/customer-streams/{id}', 'customerstream:read'],
    'customer_streams.preview' => ['POST /v1/customer-streams/preview', 'customerstream:read'],
    'customer_streams.customers' => ['GET /v1/customer-streams/{id}/customers', 'customerstream:read'],
    'customer_streams.create' => ['POST /v1/customer-streams', 'customerstream:save'],
    'customer_streams.update' => ['PUT /v1/customer-streams/{id}', 'customerstream:save'],
    'customer_streams.customers.add' => ['POST /v1/customer-streams/{id}/customers', 'customerstream:save'],
    'customer_streams.customers.remove' => ['DELETE /v1/customer-streams/{id}/customers/{customerId}', 'customerstream:save'],
    'customer_streams.delete' => ['DELETE /v1/customer-streams/{id}', 'customerstream:delete'],
    'customer_streams.index_state' => ['GET /v1/customer-streams/index-state', 'customerstream:read'],
    'customer_streams.search_index' => ['POST /v1/customer-streams/search-index', 'customerstream:search_index'],
    'customer_streams.index' => ['POST /v1/customer-streams/{id}/index', 'customerstream:save'],
    'customer_streams.chart' => ['GET /v1/customer-streams/chart', 'customerstream:charts'],
    'customer_streams.chart_per_stream' => ['GET /v1/customer-streams/chart/amount-per-stream', 'customerstream:charts'],
];
