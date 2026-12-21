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
 * Admin API, module "shared-records": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    // The rights belong to the type in the path and are checked by the controller (RegisteredRights)
    'entities.types' => ['GET /v1/entities', 'authenticated'],
    'entities.search' => ['GET /v1/entities/{type}', 'authenticated'],
    'translations.overview' => ['GET /v1/translations/{type}/{id}', 'authenticated'],
    'translations.get' => ['GET /v1/translations/{type}/{id}/{shopId}', 'authenticated'],
    'translations.update' => ['PUT /v1/translations/{type}/{id}/{shopId}', 'authenticated'],
    'usages.get' => ['GET /v1/usages/{type}', 'authenticated'],
];
