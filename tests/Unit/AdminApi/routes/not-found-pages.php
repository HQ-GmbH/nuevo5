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
 * Admin API, module "not-found-pages": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'not_found_pages.overview' => ['GET /v1/not-found-pages/overview', 'systeminfo:read'],
    'not_found_pages.update_settings' => ['PUT /v1/not-found-pages/settings', 'systeminfo:update'],
    'not_found_pages.schema' => ['GET /v1/not-found-pages/schema', 'systeminfo:read'],
    'not_found_pages.list' => ['GET /v1/not-found-pages', 'systeminfo:read'],
    'not_found_pages.redirect' => ['PUT /v1/not-found-pages/{id}/redirect', 'systeminfo:update'],
    'not_found_pages.redirect.delete' => ['DELETE /v1/not-found-pages/{id}/redirect', 'systeminfo:update'],
    'not_found_pages.delete_many' => ['POST /v1/not-found-pages/delete', 'systeminfo:update'],
    'not_found_pages.clear' => ['DELETE /v1/not-found-pages', 'systeminfo:update'],
];
