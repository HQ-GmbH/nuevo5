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
 * Admin API, module "content-types": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'content_types.list' => ['GET /v1/content-types', 'contenttypemanager:read'],
    'content_types.options' => ['GET /v1/content-type-options', 'contenttypemanager:read'],
    'content_types.detail' => ['GET /v1/content-types/{name}', 'contenttypemanager:read'],
    'content_types.create.preview' => ['POST /v1/content-type-preview', 'contenttypemanager:edit'],
    'content_types.create' => ['POST /v1/content-types', 'contenttypemanager:edit'],
    'content_types.update.preview' => ['POST /v1/content-types/{name}/change-preview', 'contenttypemanager:edit'],
    'content_types.update' => ['PUT /v1/content-types/{name}', 'contenttypemanager:edit'],
    'content_types.repair' => ['POST /v1/content-types/{name}/repair', 'contenttypemanager:edit'],
    'content_types.delete.preview' => ['GET /v1/content-types/{name}/delete-preview', 'contenttypemanager:delete'],
    'content_types.delete' => ['DELETE /v1/content-types/{name}', 'contenttypemanager:delete'],
];
