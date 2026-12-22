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
 * Admin API, module "payment-methods": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'payment_methods.list' => ['GET /v1/payment-methods', 'payment:read'],
    'payment_methods.schema' => ['GET /v1/payment-methods/schema', 'payment:read'],
    'payment_methods.detail' => ['GET /v1/payment-methods/{id}', 'payment:read'],
    'payment_methods.create' => ['POST /v1/payment-methods', 'payment:create'],
    'payment_methods.update' => ['PUT /v1/payment-methods/{id}', 'payment:update'],
    'payment_methods.order' => ['PUT /v1/payment-methods/order', 'payment:update'],
    'payment_methods.delete' => ['DELETE /v1/payment-methods/{id}', 'payment:delete'],
    'risk_rules.catalog' => ['GET /v1/risk-rules/catalog', 'riskmanagement:read'],
    'risk_rules.list' => ['GET /v1/risk-rules', 'riskmanagement:read'],
    'risk_rules.schema' => ['GET /v1/risk-rules/schema', 'riskmanagement:read'],
    'risk_rules.detail' => ['GET /v1/risk-rules/{paymentId}', 'riskmanagement:read'],
    'risk_rules.update' => ['PUT /v1/risk-rules/{paymentId}', 'riskmanagement:save'],
];
