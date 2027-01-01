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
 * Admin API, module "datev": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    // DATEV export: creating, stepping and cancelling a run also check the privilege of its kind (preview, export, finalize)
    'datev.settings' => ['GET /v1/datev/settings', 'datev:read'],
    'datev.settings.update' => ['PUT /v1/datev/settings', 'datev:settings'],
    'datev.status' => ['GET /v1/datev/status', 'datev:read'],
    'datev.oss' => ['GET /v1/datev/oss', 'datev:read'],
    'datev.exports' => ['GET /v1/datev/exports', 'datev:read'],
    'datev.log' => ['GET /v1/datev/log', 'datev:read'],
    'datev.exports.detail' => ['GET /v1/datev/exports/{id}', 'datev:read'],
    'datev.exports.check' => ['GET /v1/datev/exports/{id}/check', 'datev:read'],
    'datev.exports.protocol' => ['GET /v1/datev/exports/{id}/protocol', 'datev:export'],
    'datev.exports.confirm' => ['POST /v1/datev/exports/{id}/confirmations', 'datev:export'],
    'datev.exports.unlock' => ['POST /v1/datev/exports/{id}/unlock', 'datev:unlock'],
    'datev.runs' => ['GET /v1/datev/runs', 'datev:read'],
    'datev.runs.create' => ['POST /v1/datev/runs', 'datev:read'],
    'datev.runs.detail' => ['GET /v1/datev/runs/{id}', 'datev:read'],
    'datev.runs.step' => ['POST /v1/datev/runs/{id}/step', 'datev:read'],
    'datev.runs.cancel' => ['POST /v1/datev/runs/{id}/cancel', 'datev:read'],
    'datev.runs.items' => ['GET /v1/datev/runs/{id}/items', 'datev:read'],
    'datev.runs.file' => ['GET /v1/datev/runs/{id}/download/{file}', 'datev:export'],
    'datev.runs.delete' => ['DELETE /v1/datev/runs/{id}', 'datev:export'],
    'datev.oss.rules' => ['GET /v1/datev/oss/rules', 'datev:read'],
    'datev.oss.rules.apply' => ['POST /v1/datev/oss/rules/apply', 'datev:settings'],
    'datev.oss.rules.applied' => ['PUT /v1/datev/oss/rules/applied', 'datev:settings'],
];
