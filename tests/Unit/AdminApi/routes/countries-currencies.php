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
 * Admin API, module "countries-currencies": every route with its method, path and privilege
 * (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'countries.list' => ['GET /v1/countries', 'config:read'],
    'countries.schema' => ['GET /v1/countries/schema', 'config:read'],
    'countries.create' => ['POST /v1/countries', 'config:create'],
    'countries.detail' => ['GET /v1/countries/{id}', 'config:read'],
    'countries.update' => ['PUT /v1/countries/{id}', 'config:update'],
    'countries.delete' => ['DELETE /v1/countries/{id}', 'config:delete'],
    'countries.batch' => ['POST /v1/countries/batch', 'config:update'],
    'countries.states.create' => ['POST /v1/countries/{id}/states', 'config:update'],
    'countries.states.update' => ['PUT /v1/countries/{id}/states/{stateId}', 'config:update'],
    'countries.states.delete' => ['DELETE /v1/countries/{id}/states/{stateId}', 'config:update'],
    'country_areas.list' => ['GET /v1/country-areas', 'config:read'],
    'country_areas.schema' => ['GET /v1/country-areas/schema', 'config:read'],
    'country_areas.create' => ['POST /v1/country-areas', 'config:create'],
    'country_areas.detail' => ['GET /v1/country-areas/{id}', 'config:read'],
    'country_areas.update' => ['PUT /v1/country-areas/{id}', 'config:update'],
    'country_areas.delete' => ['DELETE /v1/country-areas/{id}', 'config:delete'],
    'currencies.list' => ['GET /v1/currencies', 'config:read'],
    'currencies.schema' => ['GET /v1/currencies/schema', 'config:read'],
    'currencies.create' => ['POST /v1/currencies', 'config:create'],
    'currencies.detail' => ['GET /v1/currencies/{id}', 'config:read'],
    'currencies.update' => ['PUT /v1/currencies/{id}', 'config:update'],
    'currencies.delete' => ['DELETE /v1/currencies/{id}', 'config:delete'],
    'locales.list' => ['GET /v1/locales', 'config:read'],
    'locales.schema' => ['GET /v1/locales/schema', 'config:read'],
    'locales.create' => ['POST /v1/locales', 'config:create'],
    'locales.detail' => ['GET /v1/locales/{id}', 'config:read'],
    'locales.update' => ['PUT /v1/locales/{id}', 'config:update'],
    'locales.delete' => ['DELETE /v1/locales/{id}', 'config:delete'],
    'units.list' => ['GET /v1/units', 'config:read'],
    'units.schema' => ['GET /v1/units/schema', 'config:read'],
    'units.create' => ['POST /v1/units', 'config:create'],
    'units.detail' => ['GET /v1/units/{id}', 'config:read'],
    'units.update' => ['PUT /v1/units/{id}', 'config:update'],
    'units.delete' => ['DELETE /v1/units/{id}', 'config:delete'],
    'number_ranges.list' => ['GET /v1/number-ranges', 'config:read'],
    'number_ranges.schema' => ['GET /v1/number-ranges/schema', 'config:read'],
    'number_ranges.create' => ['POST /v1/number-ranges', 'config:create'],
    'number_ranges.detail' => ['GET /v1/number-ranges/{id}', 'config:read'],
    'number_ranges.update' => ['PUT /v1/number-ranges/{id}', 'config:update'],
    'number_ranges.delete' => ['DELETE /v1/number-ranges/{id}', 'config:delete'],
    'number_ranges.missing' => ['GET /v1/number-ranges/missing', 'config:read'],
    'number_ranges.check' => ['GET /v1/number-ranges/{id}/check', 'config:read'],
    'number_ranges.number' => ['PUT /v1/number-ranges/{id}/number', 'config:update'],
];
