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
 * Admin API, module "shops": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'shops.list' => ['GET /v1/shops', 'authenticated'],
    'shops.overview' => ['GET /v1/shops/overview', 'config:read'],
    'shops.overview.schema' => ['GET /v1/shops/overview/schema', 'config:read'],
    'shops.form_options' => ['GET /v1/shops/form-options', 'config:read'],
    'shops.detail' => ['GET /v1/shops/{id}', 'config:read'],
    'shops.create' => ['POST /v1/shops', 'config:create'],
    'shops.update' => ['PUT /v1/shops/{id}', 'config:update'],
    'shops.delete' => ['DELETE /v1/shops/{id}', 'config:delete'],
];
