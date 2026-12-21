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
 * Admin API, module "integration-tokens": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'integration_tokens.list' => ['GET /v1/integration-tokens', 'usermanager:read'],
    'integration_tokens.create' => ['POST /v1/integration-tokens', 'usermanager:create'],
    'integration_tokens.revoke' => ['DELETE /v1/integration-tokens/{id}', 'usermanager:delete'],
    'roles.list' => ['GET /v1/roles', 'usermanager:read'],
];
