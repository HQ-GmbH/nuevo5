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
 * Admin API, module "plugin-management": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'plugin_rescue.deactivate' => ['POST /v1/plugin-rescue/{name}/deactivate', 'pluginmanager:install'],
    'plugin_rescue.list' => ['GET /v1/plugin-rescue', 'pluginmanager:install'],
    'plugin_rescue.withdraw' => ['POST /v1/plugin-rescue/{name}/withdraw', 'pluginmanager:install'],
    'plugin_uploads.apply' => ['POST /v1/plugin-uploads/{id}/apply', 'pluginmanager:upload'],
    'plugin_uploads.create' => ['POST /v1/plugin-uploads', 'pluginmanager:upload'],
    'plugin_uploads.delete' => ['DELETE /v1/plugin-uploads/{id}', 'pluginmanager:upload'],
    'plugin_uploads.info' => ['GET /v1/plugin-uploads', 'pluginmanager:read'],
    'plugin_uploads.read' => ['GET /v1/plugin-uploads/{id}', 'pluginmanager:upload'],
    'plugin_uploads.source' => ['POST /v1/plugin-uploads/source', 'pluginmanager:upload'],
    'plugins.activate' => ['POST /v1/plugins/{name}/activate', 'pluginmanager:install'],
    'plugins.deactivate' => ['POST /v1/plugins/{name}/deactivate', 'pluginmanager:install'],
    'plugins.delete' => ['DELETE /v1/plugins/{name}', 'pluginmanager:install'],
    'plugins.details' => ['GET /v1/plugins/{name}/details', 'pluginmanager:read'],
    'plugins.icon' => ['GET /v1/plugins/{name}/icon', 'pluginmanager:read'],
    'plugins.install' => ['POST /v1/plugins/{name}/install', 'pluginmanager:install'],
    'plugins.load_check' => ['GET /v1/plugin-load-check', 'pluginmanager:read'],
    'plugins.refresh' => ['POST /v1/plugins/refresh', 'pluginmanager:read'],
    'plugins.safe_mode' => ['GET /v1/plugin-safe-mode', 'pluginmanager:read'],
    'plugins.safe_mode_set' => ['PUT /v1/plugin-safe-mode', 'pluginmanager:install'],
    'plugins.uninstall' => ['POST /v1/plugins/{name}/uninstall', 'pluginmanager:install'],
    'plugins.update' => ['POST /v1/plugins/{name}/update', 'pluginmanager:update'],
];
