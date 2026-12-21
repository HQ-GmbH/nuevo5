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
 * Admin API, module "list-exports": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 * The privilege depends on the list exported; the controller checks it before it reads anything (ListExportTest).
 */
return [
    'list_exports.create' => ['POST /v1/list-exports', 'authenticated'],
    'list_exports.delete' => ['DELETE /v1/list-exports/{id}', 'authenticated'],
    'list_exports.detail' => ['GET /v1/list-exports/{id}', 'authenticated'],
    'list_exports.download' => ['GET /v1/list-exports/{id}/download', 'authenticated'],
    'list_exports.list' => ['GET /v1/list-exports', 'authenticated'],
    'list_exports.step' => ['POST /v1/list-exports/{id}/step', 'authenticated'],
];
