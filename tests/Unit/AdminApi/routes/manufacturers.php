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
 * Admin API, module "manufacturers": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'manufacturers.list' => ['GET /v1/manufacturers', 'supplier:read'],
    'manufacturers.schema' => ['GET /v1/manufacturers/schema', 'supplier:read'],
    'manufacturers.detail' => ['GET /v1/manufacturers/{id}', 'supplier:read'],
    'manufacturers.create' => ['POST /v1/manufacturers', 'supplier:create'],
    'manufacturers.update' => ['PUT /v1/manufacturers/{id}', 'supplier:update'],
    'manufacturers.delete' => ['DELETE /v1/manufacturers/{id}', 'supplier:delete'],
    'manufacturers.delete_many' => ['POST /v1/manufacturers/delete', 'supplier:delete'],
    'premiums.list' => ['GET /v1/premiums', 'premium:read'],
    'premiums.schema' => ['GET /v1/premiums/schema', 'premium:read'],
    'premiums.form_options' => ['GET /v1/premiums/form-options', 'premium:read'],
    'premiums.detail' => ['GET /v1/premiums/{id}', 'premium:read'],
    'premiums.create' => ['POST /v1/premiums', 'premium:create'],
    'premiums.update' => ['PUT /v1/premiums/{id}', 'premium:update'],
    'premiums.delete' => ['DELETE /v1/premiums/{id}', 'premium:delete'],
    'premiums.delete_many' => ['POST /v1/premiums/delete', 'premium:delete'],
];
