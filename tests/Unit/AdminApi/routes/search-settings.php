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
 * Admin API, module "search-settings": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'search_fields.list' => ['GET /v1/search-fields', 'config:read'],
    'search_fields.schema' => ['GET /v1/search-fields/schema', 'config:read'],
    'search_fields.form_options' => ['GET /v1/search-fields/form-options', 'config:read'],
    'search_fields.detail' => ['GET /v1/search-fields/{id}', 'config:read'],
    'search_fields.create' => ['POST /v1/search-fields', 'config:create'],
    'search_fields.update' => ['PUT /v1/search-fields/{id}', 'config:update'],
    'search_fields.delete' => ['DELETE /v1/search-fields/{id}', 'config:delete'],
    'search_index.status' => ['GET /v1/search-index', 'config:read'],
    'search_index.rebuild' => ['POST /v1/search-index/rebuild', 'performance:update'],
    'search_facets.list' => ['GET /v1/search-facets', 'config:read'],
    'search_facets.form_options' => ['GET /v1/search-facets/form-options', 'config:read'],
    'search_facets.detail' => ['GET /v1/search-facets/{id}', 'config:read'],
    'search_facets.create' => ['POST /v1/search-facets', 'config:create'],
    'search_facets.update' => ['PUT /v1/search-facets/{id}', 'config:update'],
    'search_facets.delete' => ['DELETE /v1/search-facets/{id}', 'config:delete'],
    'search_facets.order' => ['PUT /v1/search-facets/order', 'config:update'],
    'search_facets.preview' => ['POST /v1/search-facets/preview', 'config:read'],
    'search_sortings.list' => ['GET /v1/search-sortings', 'config:read'],
    'search_sortings.form_options' => ['GET /v1/search-sortings/form-options', 'config:read'],
    'search_sortings.detail' => ['GET /v1/search-sortings/{id}', 'config:read'],
    'search_sortings.create' => ['POST /v1/search-sortings', 'config:create'],
    'search_sortings.update' => ['PUT /v1/search-sortings/{id}', 'config:update'],
    'search_sortings.delete' => ['DELETE /v1/search-sortings/{id}', 'config:delete'],
    'search_sortings.order' => ['PUT /v1/search-sortings/order', 'config:update'],
    'search_sortings.preview' => ['POST /v1/search-sortings/preview', 'config:read'],
];
