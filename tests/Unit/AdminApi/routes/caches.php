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
 * Admin API, module "caches": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'caches.list' => ['GET /v1/caches', 'performance:read'],
    'caches.clear' => ['POST /v1/caches/clear', 'authenticated'],
    'performance.mode' => ['GET /v1/performance/mode', 'performance:read'],
    'performance.mode.update' => ['PUT /v1/performance/mode', 'performance:update'],
    'performance.checks' => ['GET /v1/performance/checks', 'performance:read'],
    'performance.settings' => ['GET /v1/performance/settings', 'performance:read'],
    'performance.settings.update' => ['PUT /v1/performance/settings', 'performance:update'],
    'sitemap.shops' => ['GET /v1/sitemap/shops', 'performance:read'],
    'sitemap.custom_urls' => ['GET /v1/sitemap/custom-urls', 'performance:read'],
    'sitemap.custom_urls.update' => ['PUT /v1/sitemap/custom-urls', 'performance:update'],
    'sitemap.exclusions' => ['GET /v1/sitemap/exclusions', 'performance:read'],
    'sitemap.exclusions.update' => ['PUT /v1/sitemap/exclusions', 'performance:update'],
];
