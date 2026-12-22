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
 * Admin API, module "forms": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'forms.list' => ['GET /v1/forms', 'form:read'],
    'forms.schema' => ['GET /v1/forms/schema', 'form:read'],
    'forms.detail' => ['GET /v1/forms/{id}', 'form:read'],
    'forms.preview' => ['POST /v1/forms/{id}/preview', 'form:read'],
    'forms.create' => ['POST /v1/forms', 'form:createupdate'],
    'forms.update' => ['PUT /v1/forms/{id}', 'form:createupdate'],
    'forms.duplicate' => ['POST /v1/forms/{id}/duplicate', 'form:createupdate'],
    'forms.delete' => ['DELETE /v1/forms/{id}', 'form:delete'],
    'forms.delete_many' => ['POST /v1/forms/delete', 'form:delete'],
    'forms.fields.create' => ['POST /v1/forms/{id}/fields', 'form:createupdate'],
    'forms.fields.order' => ['PUT /v1/forms/{id}/fields/order', 'form:createupdate'],
    'forms.fields.update' => ['PUT /v1/forms/{id}/fields/{fieldId}', 'form:createupdate'],
    'forms.fields.delete' => ['DELETE /v1/forms/{id}/fields/{fieldId}', 'form:createupdate'],
];
