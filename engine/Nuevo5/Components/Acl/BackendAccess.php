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

namespace Nuevo5\Components\Acl;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Throwable;

/**
 * Changes to backend users, roles and rights: one after the other, never without a remaining administrator, and with
 * the end of the affected sessions. The Admin API, the user manager of the Ext JS backend and the REST API use it.
 */
class BackendAccess
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Runs a change in a transaction. All roles are locked first, so changes of several people at the same time wait
     * for each other and each one sees the result of the one before. If no active administrator remains, everything is
     * rolled back.
     *
     * Read users and roles inside of $change, and refresh() entities that were loaded before.
     *
     * @template T
     *
     * @param callable(RoleRights): T $change receives the rights as they are when the change begins
     *
     * @throws LastAdministratorException
     *
     * @return T
     */
    public function change(callable $change): mixed
    {
        $this->connection->beginTransaction();
        try {
            // Must be the first statement: it waits for other changes before the transaction reads anything
            $this->connection->executeQuery('SELECT id FROM s_core_auth_roles ORDER BY id FOR UPDATE')->fetchFirstColumn();
            $rights = $this->roleRights();
            $before = $this->countAdministrators($rights);
            $result = $change($rights);
            if ($before > 0 && $this->countAdministrators($this->roleRights()) === 0) {
                throw new LastAdministratorException();
            }
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }

    /**
     * Rights of all roles as stored, not those of the ACL of the running request.
     */
    public function roleRights(): RoleRights
    {
        $parents = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, parentID FROM s_core_auth_roles') as $role) {
            $parents[(int) $role['id']] = $role['parentID'] === null ? null : (int) $role['parentID'];
        }

        $rights = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT rule.roleID, resource.name AS resource, privilege.name AS privilege
             FROM s_core_acl_roles AS rule
             LEFT JOIN s_core_acl_resources AS resource ON resource.id = rule.resourceID
             LEFT JOIN s_core_acl_privileges AS privilege ON privilege.id = rule.privilegeID
             WHERE (rule.resourceID IS NULL OR resource.id IS NOT NULL)
             AND (rule.privilegeID IS NULL OR privilege.id IS NOT NULL)'
        );
        foreach ($rows as $row) {
            $rights[(int) $row['roleID']][] = [
                'resource' => $row['resource'] === null ? null : (string) $row['resource'],
                'privilege' => $row['privilege'] === null ? null : (string) $row['privilege'],
            ];
        }

        return new RoleRights($parents, $rights);
    }

    /**
     * Role of an active user as stored; the identity in the session keeps the role of the sign-in.
     */
    public function roleOfUser(int $userId): ?int
    {
        $roleId = $this->connection->fetchOne('SELECT roleID FROM s_core_auth WHERE id = ? AND active = 1', [$userId]);

        return $roleId === false ? null : (int) $roleId;
    }

    /**
     * Ends the backend sessions of users: both backends accept a session only while the user names it.
     *
     * @param list<int> $userIds
     */
    public function endSessions(array $userIds): void
    {
        if ($userIds !== []) {
            $this->connection->executeStatement('UPDATE s_core_auth SET sessionID = NULL WHERE id IN (?)', [$userIds], [ArrayParameterType::INTEGER]);
        }
    }

    /**
     * Ends the sessions of all users of a role and of the roles that inherit from it.
     */
    public function endSessionsOfRole(int $roleId): void
    {
        $rights = $this->roleRights();
        $roles = array_values(array_filter(
            array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_auth_roles')),
            static fn (int $id): bool => \in_array($roleId, $rights->lineage($id), true)
        ));
        $this->connection->executeStatement('UPDATE s_core_auth SET sessionID = NULL WHERE roleID IN (?)', [$roles], [ArrayParameterType::INTEGER]);
    }

    /**
     * Active users with an active administrator role. A lock after failed sign-ins does not count, it ends by itself.
     */
    private function countAdministrators(RoleRights $rights): int
    {
        $count = 0;
        $rows = $this->connection->fetchAllAssociative(
            'SELECT u.roleID, COUNT(*) AS users
             FROM s_core_auth u
             INNER JOIN s_core_auth_roles r ON r.id = u.roleID AND r.enabled = 1
             WHERE u.active = 1
             GROUP BY u.roleID'
        );
        foreach ($rows as $row) {
            if ($rights->isAdministrator((int) $row['roleID'])) {
                $count += (int) $row['users'];
            }
        }

        return $count;
    }
}
