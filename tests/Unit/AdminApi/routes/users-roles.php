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
 * Admin API, module "users-roles": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'users.schema' => ['GET /v1/users/schema', 'usermanager:read'],
    'users.list' => ['GET /v1/users', 'usermanager:read'],
    'users.form_options' => ['GET /v1/users/form-options', 'usermanager:read'],
    'users.detail' => ['GET /v1/users/{id}', 'usermanager:read'],
    'users.create' => ['POST /v1/users', 'usermanager:create'],
    'users.update' => ['PUT /v1/users/{id}', 'usermanager:update'],
    'users.unlock' => ['POST /v1/users/{id}/unlock', 'usermanager:update'],
    'users.api_key_create' => ['POST /v1/users/{id}/api-key', 'usermanager:update'],
    'users.api_key_delete' => ['DELETE /v1/users/{id}/api-key', 'usermanager:update'],
    'users.delete' => ['DELETE /v1/users/{id}', 'usermanager:delete'],
    'users.delete_many' => ['POST /v1/users/delete', 'usermanager:delete'],
    'roles.list' => ['GET /v1/roles', 'usermanager:read'],
    'roles.detail' => ['GET /v1/roles/{id}', 'usermanager:read'],
    'roles.create' => ['POST /v1/roles', 'usermanager:create'],
    'roles.update' => ['PUT /v1/roles/{id}', 'usermanager:update'],
    'roles.delete' => ['DELETE /v1/roles/{id}', 'usermanager:delete'],
    'roles.privileges' => ['GET /v1/roles/{id}/privileges', 'usermanager:read'],
    'roles.save_privileges' => ['PUT /v1/roles/{id}/privileges', 'usermanager:update'],
    'profile.get' => ['GET /v1/profile', 'authenticated'],
    'profile.update' => ['PUT /v1/profile', 'authenticated'],
    'profile.password' => ['POST /v1/profile/password', 'authenticated'],
    'auth.confirm_password' => ['POST /v1/auth/confirm-password', 'authenticated'],
];
