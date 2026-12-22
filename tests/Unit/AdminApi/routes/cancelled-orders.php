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
 * Admin API, module "cancelled-orders": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'orders.cancelled' => ['GET /v1/orders/cancelled', 'canceledorder:read'],
    'orders.cancelled.schema' => ['GET /v1/orders/cancelled/schema', 'canceledorder:read'],
    'orders.cancelled.detail' => ['GET /v1/orders/cancelled/{id}', 'canceledorder:read'],
    'orders.cancelled.convert' => ['POST /v1/orders/cancelled/{id}/convert', 'order:update'],
    'orders.cancelled.delete' => ['DELETE /v1/orders/cancelled/{id}', 'canceledorder:delete'],
    'orders.cancelled.delete_many' => ['POST /v1/orders/cancelled/delete', 'canceledorder:delete'],
    'orders.cancelled.vouchers' => ['GET /v1/orders/cancelled/{id}/vouchers', 'canceledorder:update'],
    'orders.cancelled.contact.preview' => ['POST /v1/orders/cancelled/{id}/contact/preview', 'canceledorder:update'],
    'orders.cancelled.contact' => ['POST /v1/orders/cancelled/{id}/contact', 'canceledorder:update'],
];
