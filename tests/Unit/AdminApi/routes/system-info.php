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
 * Admin API, module "system-info": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'system.requirements' => ['GET /v1/system/requirements', 'systeminfo:read'],
    'system.webserver.check' => ['POST /v1/system/webserver/check', 'systeminfo:read'],
    'system.paths' => ['GET /v1/system/paths', 'systeminfo:read'],
    'system.integrity' => ['GET /v1/system/integrity', 'systeminfo:read'],
    'system.versions' => ['GET /v1/system/versions', 'systeminfo:read'],
    'system.libraries' => ['GET /v1/system/libraries', 'systeminfo:read'],
    'system.optimizers' => ['GET /v1/system/optimizers', 'systeminfo:read'],
    'system.php' => ['GET /v1/system/php', 'systeminfo:read'],
    'logs.backend.schema' => ['GET /v1/logs/backend/schema', 'log:read'],
    'logs.backend.list' => ['GET /v1/logs/backend', 'log:read'],
    'logs.backend.delete' => ['POST /v1/logs/backend/delete', 'log:delete'],
    'logs.system.list' => ['GET /v1/logs/system', 'log:system'],
    'logs.system.read' => ['GET /v1/logs/system/{name}', 'log:system'],
    'logs.system.download' => ['GET /v1/logs/system/{name}/download', 'log:system'],
    'cronjobs.schema' => ['GET /v1/cronjobs/schema', 'config:read'],
    'cronjobs.list' => ['GET /v1/cronjobs', 'config:read'],
    'cronjobs.status' => ['GET /v1/cronjobs/status', 'config:read'],
    'cronjobs.actions' => ['GET /v1/cronjobs/actions', 'config:read'],
    'cronjobs.create' => ['POST /v1/cronjobs', 'config:create'],
    'cronjobs.detail' => ['GET /v1/cronjobs/{id}', 'config:read'],
    'cronjobs.update' => ['PUT /v1/cronjobs/{id}', 'config:update'],
    'cronjobs.delete' => ['DELETE /v1/cronjobs/{id}', 'config:delete'],
    'cronjobs.release' => ['POST /v1/cronjobs/{id}/release', 'config:update'],
    'cronjobs.run' => ['POST /v1/cronjobs/{id}/run', 'config:update'],
];
