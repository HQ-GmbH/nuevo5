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
 * Admin API, module "taxes-customer-groups": every route with its method, path and privilege
 * (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'taxes.list' => ['GET /v1/taxes', 'config:read'],
    'taxes.schema' => ['GET /v1/taxes/schema', 'config:read'],
    'taxes.create' => ['POST /v1/taxes', 'config:create'],
    'taxes.detail' => ['GET /v1/taxes/{id}', 'config:read'],
    'taxes.update' => ['PUT /v1/taxes/{id}', 'config:update'],
    'taxes.delete' => ['DELETE /v1/taxes/{id}', 'config:delete'],
    'taxes.resolve' => ['GET /v1/taxes/{id}/resolve', 'config:read'],
    'taxes.rules.create' => ['POST /v1/taxes/{id}/rules', 'config:update'],
    'taxes.rules.update' => ['PUT /v1/taxes/{id}/rules/{ruleId}', 'config:update'],
    'taxes.rules.delete' => ['DELETE /v1/taxes/{id}/rules/{ruleId}', 'config:update'],
    'customer_groups.list' => ['GET /v1/customer-groups', 'config:read'],
    'customer_groups.schema' => ['GET /v1/customer-groups/schema', 'config:read'],
    'customer_groups.create' => ['POST /v1/customer-groups', 'config:create'],
    'customer_groups.detail' => ['GET /v1/customer-groups/{id}', 'config:read'],
    'customer_groups.update' => ['PUT /v1/customer-groups/{id}', 'config:update'],
    'customer_groups.delete' => ['DELETE /v1/customer-groups/{id}', 'config:delete'],
    'customer_groups.move_customers' => ['POST /v1/customer-groups/{id}/customers/move', 'customer:update'],
    'price_groups.list' => ['GET /v1/price-groups', 'config:read'],
    'price_groups.schema' => ['GET /v1/price-groups/schema', 'config:read'],
    'price_groups.create' => ['POST /v1/price-groups', 'config:create'],
    'price_groups.detail' => ['GET /v1/price-groups/{id}', 'config:read'],
    'price_groups.update' => ['PUT /v1/price-groups/{id}', 'config:update'],
    'price_groups.delete' => ['DELETE /v1/price-groups/{id}', 'config:delete'],
];
