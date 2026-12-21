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
 * Admin API, module "background-runs": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    // Progress of one run; the right depends on the type of the run
    'background_runs.get' => ['GET /v1/background-runs/{type}/{id}', 'authenticated'],
    // State of the background processing (hint in the backend)
    'background_runs.status' => ['GET /v1/background-runs/status', 'authenticated'],
];
