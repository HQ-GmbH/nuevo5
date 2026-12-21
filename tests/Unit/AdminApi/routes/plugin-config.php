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
 * Admin API, module "plugin-config": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'plugin_config.list' => ['GET /v1/plugins/configurable', 'config:read'],
    'plugin_config.read' => ['GET /v1/plugins/{name}/config', 'config:read'],
    'plugin_config.update' => ['PUT /v1/plugins/{name}/config', 'config:update'],
    'plugins.list' => ['GET /v1/plugins', 'pluginmanager:read'],
    'plugins.schema' => ['GET /v1/plugins/schema', 'pluginmanager:read'],
];
