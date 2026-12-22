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
 * Admin API, module "properties": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'properties.sets.list' => ['GET /v1/property-sets', 'property:read'],
    'properties.sets.schema' => ['GET /v1/property-sets/schema', 'property:read'],
    'properties.sets.detail' => ['GET /v1/property-sets/{id}', 'property:read'],
    'properties.sets.create' => ['POST /v1/property-sets', 'property:create'],
    'properties.sets.update' => ['PUT /v1/property-sets/{id}', 'property:update'],
    'properties.sets.delete' => ['DELETE /v1/property-sets/{id}', 'property:delete'],
    'properties.groups.list' => ['GET /v1/property-groups', 'property:read'],
    'properties.groups.schema' => ['GET /v1/property-groups/schema', 'property:read'],
    'properties.groups.detail' => ['GET /v1/property-groups/{id}', 'property:read'],
    'properties.groups.create' => ['POST /v1/property-groups', 'property:create'],
    'properties.groups.update' => ['PUT /v1/property-groups/{id}', 'property:update'],
    'properties.groups.delete' => ['DELETE /v1/property-groups/{id}', 'property:delete'],
    'properties.values.list' => ['GET /v1/property-values', 'property:read'],
    'properties.values.schema' => ['GET /v1/property-values/schema', 'property:read'],
    'properties.values.detail' => ['GET /v1/property-values/{id}', 'property:read'],
    'properties.values.create' => ['POST /v1/property-values', 'property:create'],
    'properties.values.update' => ['PUT /v1/property-values/{id}', 'property:update'],
    'properties.values.delete' => ['DELETE /v1/property-values/{id}', 'property:delete'],
    'properties.values.order' => ['GET /v1/property-groups/{id}/values/order', 'property:read'],
    'properties.values.numbers' => ['GET /v1/property-groups/{id}/values/numbers', 'property:read'],
    'properties.values.number' => ['PUT /v1/property-groups/{id}/values/numbers', 'property:update'],
    'properties.values.reorder' => ['PUT /v1/property-groups/{id}/values/order', 'property:update'],
];
