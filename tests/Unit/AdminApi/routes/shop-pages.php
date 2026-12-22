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
 * Admin API, module "shop-pages": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'shop_pages.list' => ['GET /v1/shop-pages', 'site:read'],
    'shop_pages.schema' => ['GET /v1/shop-pages/schema', 'site:read'],
    'shop_pages.tree' => ['GET /v1/shop-pages/tree', 'site:read'],
    'shop_pages.detail' => ['GET /v1/shop-pages/{id}', 'site:read'],
    'shop_pages.create' => ['POST /v1/shop-pages', 'site:createSite'],
    'shop_pages.update' => ['PUT /v1/shop-pages/{id}', 'site:updateSite'],
    'shop_pages.move' => ['PUT /v1/shop-pages/{id}/position', 'site:updateSite'],
    'shop_pages.delete' => ['DELETE /v1/shop-pages/{id}', 'site:deleteSite'],
    'page_groups.list' => ['GET /v1/page-groups', 'site:read'],
    'page_groups.detail' => ['GET /v1/page-groups/{id}', 'site:read'],
    'page_groups.create' => ['POST /v1/page-groups', 'site:createGroup'],
    'page_groups.update' => ['PUT /v1/page-groups/{id}', 'site:updateSite'],
    'page_groups.delete' => ['DELETE /v1/page-groups/{id}', 'site:deleteGroup'],
];
