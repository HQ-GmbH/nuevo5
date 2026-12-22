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
 * Admin API, module "dashboard": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 * The rights belong to the tile or the group of the search, the controllers check them.
 */
return [
    'dashboard.tiles' => ['GET /v1/dashboard', 'authenticated'],
    'dashboard.tile' => ['GET /v1/dashboard/tiles/{name}', 'authenticated'],
    'dashboard.note' => ['PUT /v1/dashboard/note', 'authenticated'],
    'search' => ['GET /v1/search', 'authenticated'],
];
