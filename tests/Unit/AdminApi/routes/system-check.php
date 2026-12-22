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
 * Admin API, module "system-check": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'system_checks.list' => ['GET /v1/system-checks', 'systeminfo:read'],
    'system_checks.summary' => ['GET /v1/system-checks/summary', 'systeminfo:read'],
    'system_checks.heartbeat' => ['GET /v1/system-checks/heartbeat', 'systeminfo:heartbeat'],
    'system_checks.check' => ['POST /v1/system-checks/check', 'systeminfo:read'],
    'system_checks.findings' => ['GET /v1/system-checks/results/{key}/findings', 'systeminfo:read'],
    'system_checks.acknowledgements' => ['GET /v1/system-checks/results/{key}/acknowledgements', 'systeminfo:read'],
    'system_checks.acknowledge' => ['POST /v1/system-checks/results/{key}/acknowledgements', 'systeminfo:update'],
    'system_checks.acknowledgements.delete' => ['POST /v1/system-checks/results/{key}/acknowledgements/delete', 'systeminfo:update'],
    'system_checks.cron_alert' => ['GET /v1/system-checks/cron-alert', 'config:read'],
    'system_checks.cron_alert.update' => ['PUT /v1/system-checks/cron-alert', 'config:update'],
    'system_checks.cron_alert.test_mail' => ['POST /v1/system-checks/cron-alert/test', 'config:update'],
];
