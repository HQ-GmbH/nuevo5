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
 * Admin API, module "attributes": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'attributes.fields' => ['GET /v1/attributes/{table}', 'authenticated'],
    'attributes.tables' => ['GET /v1/attribute-tables', 'attributes:read'],
    'attributes.options' => ['GET /v1/attribute-options', 'attributes:read'],
    'attributes.manage.list' => ['GET /v1/attribute-tables/{table}/fields', 'attributes:read'],
    'attributes.manage.detail' => ['GET /v1/attribute-tables/{table}/fields/{name}', 'attributes:read'],
    'attributes.manage.impact' => ['GET /v1/attribute-tables/{table}/fields/{name}/impact', 'attributes:read'],
    'attributes.manage.create' => ['POST /v1/attribute-tables/{table}/fields', 'attributes:update'],
    'attributes.manage.update' => ['PUT /v1/attribute-tables/{table}/fields/{name}', 'attributes:update'],
    'attributes.manage.delete' => ['DELETE /v1/attribute-tables/{table}/fields/{name}', 'attributes:update'],
    'attributes.manage.reset' => ['POST /v1/attribute-tables/{table}/fields/{name}/reset', 'attributes:update'],
    'attributes.models.generate' => ['POST /v1/attribute-models/generate', 'attributes:update'],
];
