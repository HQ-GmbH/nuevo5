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

namespace Shopware\Tests\Functional\Traits;

use DateTime;
use Doctrine\DBAL\Connection;
use Shopware\Components\DependencyInjection\Container;

/**
 * Creates backend users with a role that has only some rights and signs them in. For controller test cases with
 * DatabaseTransactionBehaviour.
 */
trait BackendRoleTrait
{
    abstract public function getContainer(): Container;

    /**
     * @param array<string, list<string>> $privileges resource => privileges
     *
     * @return int id of the role
     */
    private function createRole(array $privileges): int
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_auth_roles', [
            'name' => 'n5_access_test_' . bin2hex(random_bytes(6)),
            'description' => 'test',
            'source' => 'custom',
            'enabled' => 1,
            'admin' => 0,
        ]);
        $roleId = (int) $connection->lastInsertId();
        foreach ($privileges as $resource => $names) {
            foreach ($names as $name) {
                [$resourceId, $privilegeId] = $this->privilegeIds($resource, $name);
                $connection->insert('s_core_acl_roles', ['roleID' => $roleId, 'resourceID' => $resourceId, 'privilegeID' => $privilegeId]);
            }
        }

        return $roleId;
    }

    /**
     * @return array{int, int} ids of the resource and the privilege
     */
    private function privilegeIds(string $resource, string $privilege): array
    {
        $row = $this->getContainer()->get(Connection::class)->fetchNumeric(
            'SELECT resource.id, privilege.id FROM s_core_acl_resources AS resource
             INNER JOIN s_core_acl_privileges AS privilege ON privilege.resourceID = resource.id
             WHERE resource.name = ? AND privilege.name = ?',
            [$resource, $privilege]
        );
        static::assertIsArray($row, $resource . '/' . $privilege . ' does not exist');

        return [(int) $row[0], (int) $row[1]];
    }

    /**
     * Creates a user with the role and signs in with the login action.
     *
     * @return int id of the user
     */
    private function signInWithRole(int $roleId): int
    {
        $username = 'n5_access_' . bin2hex(random_bytes(6));
        $password = bin2hex(random_bytes(8));
        $userId = $this->createBackendUser($username, $password, $roleId);

        $this->getContainer()->reset('acl');
        $this->resetWithRights();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['username' => $username, 'password' => $password]);
        $this->dispatch('backend/Login/login');
        static::assertTrue($this->View()->getAssign('success'), 'The test user could not sign in');

        return $userId;
    }

    /**
     * New request with sign-in and rights checked (the login action and other tests switch the check off).
     */
    private function resetWithRights(): void
    {
        $this->reset();
        $auth = $this->getContainer()->get('plugins')->Backend()->Auth();
        $auth->setNoAuth(false);
        $auth->setNoAcl(false);
    }

    private function createBackendUser(string $username, string $password, int $roleId): int
    {
        $registry = $this->getContainer()->get('passwordencoder');
        $encoder = $registry->getEncoderByName($registry->getDefaultPasswordEncoderName());
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_auth', [
            'roleID' => $roleId,
            'username' => $username,
            'password' => $encoder->encodePassword($password),
            'encoder' => $encoder->getName(),
            'localeID' => 1,
            'name' => $username,
            'email' => $username . '@example.org',
            'active' => 1,
            'failedlogins' => 0,
            'lockeduntil' => (new DateTime('1970-01-01'))->format('Y-m-d H:i:s'),
        ]);

        return (int) $connection->lastInsertId();
    }
}
