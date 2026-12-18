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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Roles of the backend (s_core_auth_roles), e.g. to choose the role of an access token (C1d).
 */
final class RoleController
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{items: list<array{id: int, name: string, description: string, enabled: bool, admin: bool}>}
     */
    #[AdminRoute(path: '/roles', methods: ['GET'], name: 'roles.list', acl: 'usermanager:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT id, name, description, enabled, admin FROM s_core_auth_roles ORDER BY name, id');

        return ['items' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'description' => (string) $row['description'],
            'enabled' => (bool) $row['enabled'],
            'admin' => (bool) $row['admin'],
        ], $rows)];
    }
}
