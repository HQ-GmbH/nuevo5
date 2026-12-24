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
 * Admin API, module "webhooks": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'webhooks.list' => ['GET /v1/webhooks', 'webhooks:read'],
    'webhooks.schema' => ['GET /v1/webhooks/schema', 'webhooks:read'],
    'webhooks.event_types' => ['GET /v1/webhooks/event-types', 'webhooks:read'],
    'webhooks.settings' => ['GET /v1/webhooks/settings', 'webhooks:read'],
    'webhooks.update_settings' => ['PUT /v1/webhooks/settings', 'webhooks:update'],
    'webhooks.detail' => ['GET /v1/webhooks/{id}', 'webhooks:read'],
    'webhooks.create' => ['POST /v1/webhooks', 'webhooks:create'],
    'webhooks.update' => ['PUT /v1/webhooks/{id}', 'webhooks:update'],
    'webhooks.delete' => ['DELETE /v1/webhooks/{id}', 'webhooks:delete'],
    'webhooks.renew_secret' => ['POST /v1/webhooks/{id}/secret', 'webhooks:update'],
    'webhooks.test' => ['POST /v1/webhooks/{id}/test', 'webhooks:update'],
    'webhook_deliveries.list' => ['GET /v1/webhook-deliveries', 'webhooks:read'],
    'webhook_deliveries.schema' => ['GET /v1/webhook-deliveries/schema', 'webhooks:read'],
    'webhook_deliveries.resend' => ['POST /v1/webhook-deliveries/resend', 'webhooks:update'],
];
