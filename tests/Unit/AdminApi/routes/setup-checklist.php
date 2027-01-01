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
 * Admin API, module "setup-checklist": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'setup_checklist.read' => ['GET /v1/setup-checklist', 'config:read'],
    'setup_checklist.demo_data' => ['GET /v1/setup-checklist/demo-data', 'config:read'],
    'setup_checklist.demo_data.cancel' => ['POST /v1/setup-checklist/demo-data/cancel', 'config:update'],
    'setup_checklist.demo_data.install' => ['POST /v1/setup-checklist/demo-data/install', 'config:update'],
    'setup_checklist.demo_data.removal' => ['GET /v1/setup-checklist/demo-data/removal', 'config:read'],
    'setup_checklist.demo_data.remove' => ['POST /v1/setup-checklist/demo-data/remove', 'config:update'],
    'setup_checklist.skip' => ['POST /v1/setup-checklist/items/{key}/skip', 'config:update'],
    'setup_checklist.skip.delete' => ['POST /v1/setup-checklist/items/{key}/skip/delete', 'config:update'],
];
