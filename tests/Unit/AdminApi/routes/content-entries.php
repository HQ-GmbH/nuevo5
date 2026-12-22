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
    'content_entries.form' => ['GET /v1/content-entries/{name}/form', 'authenticated'],
    'content_entries.schema' => ['GET /v1/content-entries/{name}/schema', 'authenticated'],
    'content_entries.list' => ['GET /v1/content-entries/{name}', 'authenticated'],
    'content_entries.detail' => ['GET /v1/content-entries/{name}/{id}', 'authenticated'],
    'content_entries.create' => ['POST /v1/content-entries/{name}', 'authenticated'],
    'content_entries.update' => ['PUT /v1/content-entries/{name}/{id}', 'authenticated'],
    'content_entries.delete' => ['DELETE /v1/content-entries/{name}/{id}', 'authenticated'],
    'content_entries.delete_many' => ['POST /v1/content-entries/{name}/delete', 'authenticated'],
];
