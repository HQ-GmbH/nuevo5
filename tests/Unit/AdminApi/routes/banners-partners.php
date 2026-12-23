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
 * Admin API, module "banners-partners": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'banners.list' => ['GET /v1/banners', 'banner:read'],
    'banners.schema' => ['GET /v1/banners/schema', 'banner:read'],
    'banners.detail' => ['GET /v1/banners/{id}', 'banner:read'],
    'banners.statistic' => ['GET /v1/banners/{id}/statistic', 'banner:read'],
    'banners.create' => ['POST /v1/banners', 'banner:create'],
    'banners.update' => ['PUT /v1/banners/{id}', 'banner:update'],
    'banners.delete' => ['DELETE /v1/banners/{id}', 'banner:delete'],
    'banners.delete_many' => ['POST /v1/banners/delete', 'banner:delete'],
    'partners.list' => ['GET /v1/partners', 'partner:read'],
    'partners.schema' => ['GET /v1/partners/schema', 'partner:read'],
    'partners.detail' => ['GET /v1/partners/{id}', 'partner:read'],
    'partners.create' => ['POST /v1/partners', 'partner:create'],
    'partners.update' => ['PUT /v1/partners/{id}', 'partner:update'],
    'partners.delete' => ['DELETE /v1/partners/{id}', 'partner:delete'],
    'partners.statistic' => ['GET /v1/partners/{id}/statistic', 'partner:statistic'],
    'partners.orders.list' => ['GET /v1/partners/{id}/orders', 'partner:statistic'],
    'partners.orders.schema' => ['GET /v1/partners/{id}/orders/schema', 'partner:statistic'],
];
