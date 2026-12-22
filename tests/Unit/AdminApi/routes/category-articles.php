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
 * Admin API, module "category-articles": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'categories.articles.schema' => ['GET /v1/categories/{id}/articles/schema', 'category:read'],
    'categories.articles' => ['GET /v1/categories/{id}/articles', 'category:read'],
    'categories.available_articles.schema' => ['GET /v1/categories/{id}/available-articles/schema', 'category:read'],
    'categories.available_articles' => ['GET /v1/categories/{id}/available-articles', 'category:read'],
    'categories.articles.add' => ['POST /v1/categories/{id}/articles', 'category:update'],
    'categories.articles.remove' => ['POST /v1/categories/{id}/articles/remove', 'category:update'],
    'categories.manual_sorting' => ['GET /v1/categories/{id}/manual-sorting', 'category:read'],
    'categories.manual_sorting.assign' => ['PUT /v1/categories/{id}/manual-sorting', 'category:update'],
    'categories.manual_sorting.release' => ['POST /v1/categories/{id}/manual-sorting/release', 'category:update'],
    'categories.manual_sorting.reset' => ['DELETE /v1/categories/{id}/manual-sorting', 'category:update'],
    'categories.listing' => ['GET /v1/categories/{id}/listing', 'category:read'],
    'categories.listing.update' => ['PUT /v1/categories/{id}/listing', 'category:update'],
    'categories.listing.copy' => ['POST /v1/categories/{id}/listing/copy', 'category:update'],
    'categories.duplicate' => ['POST /v1/categories/{id}/duplicate', 'category:create'],
];
