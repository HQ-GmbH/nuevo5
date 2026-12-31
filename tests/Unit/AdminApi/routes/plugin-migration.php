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
 * Admin API, module "plugin-migration": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    // Administrators only, checked in the controller
    'plugin_migration.create' => ['POST /v1/plugin-migration/jobs', 'authenticated'],
    'plugin_migration.install' => ['POST /v1/plugin-migration/jobs/{id}/install', 'authenticated'],
    'plugin_migration.activate' => ['POST /v1/plugin-migration/jobs/{id}/activate', 'authenticated'],
    'plugin_migration.runs.delete' => ['DELETE /v1/plugin-migration/runs/{id}', 'authenticated'],
    'plugin_migration.list' => ['GET /v1/plugin-migration/jobs', 'authenticated'],
    'plugin_migration.delete' => ['DELETE /v1/plugin-migration/jobs/{id}', 'authenticated'],
    'plugin_migration.read' => ['GET /v1/plugin-migration/jobs/{id}', 'authenticated'],
    'plugin_migration.apply' => ['POST /v1/plugin-migration/jobs/{id}/apply', 'authenticated'],
    'plugin_migration.changes' => ['GET /v1/plugin-migration/jobs/{id}/changes', 'authenticated'],
    'plugin_migration.consent' => ['POST /v1/plugin-migration/jobs/{id}/consent', 'authenticated'],
    'plugin_migration.download' => ['GET /v1/plugin-migration/jobs/{id}/download', 'authenticated'],
];
