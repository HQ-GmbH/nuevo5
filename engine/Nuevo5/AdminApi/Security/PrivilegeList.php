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

namespace Nuevo5\AdminApi\Security;

use Doctrine\DBAL\Connection;
use WeakMap;

/**
 * All privileges of the signed-in user, so that the new backend hides what the user must not do. For display only:
 * every route checks its privilege itself.
 */
final class PrivilegeList
{
    /**
     * @var WeakMap<AdminApiContext, array<string, list<string>>>
     */
    private WeakMap $lists;

    public function __construct(private readonly Connection $connection)
    {
        $this->lists = new WeakMap();
    }

    /**
     * Allowed privileges by resource, both sorted; resources without an allowed privilege are left out. The names
     * come from one query, the decisions from the ACL the routes use.
     *
     * @return array<string, list<string>>
     */
    public function forContext(AdminApiContext $context): array
    {
        return $this->lists[$context] ??= $this->read($context);
    }

    /**
     * @return array<string, list<string>>
     */
    private function read(AdminApiContext $context): array
    {
        if ($context->getRole() === null) {
            return [];
        }
        $privileges = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT r.name AS resource, p.name AS privilege
             FROM s_core_acl_resources r
             INNER JOIN s_core_acl_privileges p ON p.resourceID = r.id'
        ) as $row) {
            $resource = (string) $row['resource'];
            $privilege = (string) $row['privilege'];
            if ($context->isAllowed($resource, $privilege)) {
                $privileges[$resource][$privilege] = $privilege;
            }
        }
        ksort($privileges, \SORT_STRING);

        return array_map(static function (array $names): array {
            sort($names, \SORT_STRING);

            return $names;
        }, $privileges);
    }
}
