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
 * Admin API, module "stock-notifications": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'stock_notifications.overview' => ['GET /v1/stock-notifications/overview', 'notification:read'],
    'stock_notifications.update_settings' => ['PUT /v1/stock-notifications/settings', 'notification:delete'],
    'stock_notifications.articles.list' => ['GET /v1/stock-notifications/articles', 'notification:read'],
    'stock_notifications.articles.schema' => ['GET /v1/stock-notifications/articles/schema', 'notification:read'],
    'stock_notifications.list' => ['GET /v1/stock-notifications', 'notification:read'],
    'stock_notifications.schema' => ['GET /v1/stock-notifications/schema', 'notification:read'],
    'stock_notifications.delete' => ['DELETE /v1/stock-notifications/{id}', 'notification:delete'],
    'stock_notifications.delete_many' => ['POST /v1/stock-notifications/delete', 'notification:delete'],
];
