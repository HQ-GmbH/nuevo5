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
 * Admin API, module "maintenance-runs": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'maintenance_runs.list' => ['GET /v1/maintenance-runs', 'performance:read'],
    'maintenance_runs.create' => ['POST /v1/maintenance-runs', 'authenticated'],
    'maintenance_runs.detail' => ['GET /v1/maintenance-runs/{id}', 'performance:read'],
    'maintenance_runs.pause' => ['POST /v1/maintenance-runs/{id}/pause', 'authenticated'],
    'maintenance_runs.resume' => ['POST /v1/maintenance-runs/{id}/resume', 'authenticated'],
    'maintenance_runs.cancel' => ['POST /v1/maintenance-runs/{id}/cancel', 'authenticated'],
    'maintenance_runs.category_check' => ['GET /v1/maintenance-runs/category-check', 'performance:read'],
    'maintenance_runs.page_kinds' => ['GET /v1/maintenance-runs/page-kinds', 'performance:read'],
    'maintenance_runs.page_kinds.update' => ['PUT /v1/maintenance-runs/page-kinds', 'authenticated'],
];
