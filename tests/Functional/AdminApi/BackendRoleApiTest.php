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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Roles of the backend and their rights (docs/backend/users-roles.md).
 */
class BackendRoleApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const MANAGE = ['usermanager' => ['read', 'create', 'update', 'delete']];

    public function testCreateChangeAndDelete(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $source = $this->createBackendRole(['customer' => ['read', 'detail']]);
        $created = $this->requestJson(201, 'POST', '/v1/roles', ['name' => ' n5 Lager ', 'description' => 'Test', 'copyFrom' => $source]);
        $id = $created['id'];
        static::assertSame(['n5 Lager', true, false, false, 'custom', 0], [$created['name'], $created['enabled'], $created['admin'], $created['protected'], $created['source'], $created['users']]);
        static::assertSame($this->rules($source), $this->rules($id));

        static::assertSame('taken', $this->requestJson(422, 'POST', '/v1/roles', ['name' => 'n5 lager'])['errors'][0]['code']);
        static::assertSame('required', $this->requestJson(422, 'POST', '/v1/roles', [])['errors'][0]['code']);
        static::assertSame('administrator', $this->requestJson(422, 'POST', '/v1/roles', ['name' => 'n5', 'copyFrom' => 1])['errors'][0]['code']);

        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/roles/' . $id, ['changed' => 'h:0', 'name' => 'n5 Versand'])['code']);
        $saved = $this->requestJson(200, 'PUT', '/v1/roles/' . $id, ['changed' => $created['changed'], 'name' => 'n5 Versand']);
        static::assertSame(['n5 Versand', 'Test', false], [$saved['name'], $saved['description'], $saved['signedOut']]);
        static::assertSame('n5 Versand', $this->requestJson(200, 'GET', '/v1/roles/' . $id)['name']);

        // In use by a user, an access token or another role
        $user = $this->createBackendUser('n5_target', 'n5-test-secret', $id);
        static::assertSame(['in_use', 'user'], $this->usage($id));
        $this->connection()->delete('s_core_auth', ['id' => $user]);
        $tokens = $this->getContainer()->get(IntegrationTokenRepository::class);
        $token = $tokens->create('n5', $id, null, null)['id'];
        static::assertSame(['in_use', 'access-token'], $this->usage($id));
        $tokens->revoke($token);
        $this->connection()->update('s_core_auth_roles', ['parentID' => (int) $id], ['id' => $source]);
        static::assertSame(['in_use', 'role'], $this->usage($id));
        static::assertSame(['id' => $id, 'name' => 'n5 Versand'], $this->requestJson(200, 'GET', '/v1/roles/' . $source)['parent']);
        $this->connection()->update('s_core_auth_roles', ['parentID' => null], ['id' => $source]);

        $this->requestJson(204, 'DELETE', '/v1/roles/' . $id);
        static::assertSame([], $this->rules($id));
        $this->requestJson(404, 'GET', '/v1/roles/' . $id);
        $this->requestJson(404, 'PUT', '/v1/roles/' . $id, ['changed' => null]);
    }

    public function testRoleOfTheInstallationIsProtected(): void
    {
        $this->signIn();
        $this->confirmPassword();
        static::assertTrue($this->requestJson(200, 'GET', '/v1/roles/1')['protected']);
        foreach (['name' => 'n5', 'enabled' => false, 'admin' => false] as $field => $value) {
            static::assertSame('protected_role', $this->requestJson(409, 'PUT', '/v1/roles/1', ['changed' => null, 'force' => true, $field => $value])['code'], $field);
        }
        static::assertSame('protected_role', $this->requestJson(409, 'DELETE', '/v1/roles/1')['code']);
        static::assertSame('n5', $this->requestJson(200, 'PUT', '/v1/roles/1', ['changed' => null, 'force' => true, 'description' => 'n5'])['description']);
        static::assertSame('administrator_role', $this->requestJson(409, 'PUT', '/v1/roles/1/privileges', ['changed' => null, 'force' => true, 'resources' => [], 'privileges' => []])['code']);
    }

    public function testNobodyGivesMoreRightsThanTheOwnOnes(): void
    {
        $bigger = $this->createBackendRole(['customer' => ['read', 'delete']]);
        $smaller = $this->createBackendRole(['customer' => ['read']]);
        $me = $this->signInWithPrivileges(self::MANAGE + ['customer' => ['read']]);
        $own = (int) $this->connection()->fetchOne('SELECT roleID FROM s_core_auth WHERE id = ?', [$me]);
        $this->confirmPassword();

        static::assertSame('administrators_only', $this->requestJson(403, 'POST', '/v1/roles', ['name' => 'n5', 'admin' => true])['code']);
        static::assertSame('administrators_only', $this->requestJson(403, 'PUT', '/v1/roles/' . $own, ['changed' => null, 'force' => true, 'admin' => true])['code']);
        static::assertSame('role_exceeds', $this->requestJson(403, 'POST', '/v1/roles', ['name' => 'n5', 'copyFrom' => $bigger])['code']);
        foreach ([1, $bigger] as $roleId) {
            static::assertSame('role_exceeds', $this->requestJson(403, 'PUT', '/v1/roles/' . $roleId, ['changed' => null, 'force' => true, 'description' => 'n5'])['code']);
            static::assertSame('role_exceeds', $this->requestJson(403, 'DELETE', '/v1/roles/' . $roleId)['code']);
            static::assertSame('role_exceeds', $this->requestJson(403, 'PUT', '/v1/roles/' . $roleId . '/privileges', ['changed' => null, 'force' => true, 'resources' => [], 'privileges' => []])['code']);
        }

        $before = $this->rules($own);
        [$customer, $delete] = $this->privilege('customer', 'delete');
        foreach ([[[], [$delete]], [[$customer], []]] as [$resources, $privileges]) {
            foreach ([$own, $smaller] as $roleId) {
                $answer = $this->requestJson(403, 'PUT', '/v1/roles/' . $roleId . '/privileges', ['changed' => null, 'force' => true, 'resources' => $resources, 'privileges' => $privileges]);
                static::assertSame('privilege_exceeds', $answer['code']);
                static::assertContains($resources !== [] ? 'customer' : 'customer:delete', $answer['privileges']);
            }
        }
        static::assertSame($before, $this->rules($own));

        // Own rights may be passed on
        $new = $this->requestJson(201, 'POST', '/v1/roles', ['name' => 'n5', 'copyFrom' => $smaller])['id'];
        $this->requestJson(200, 'PUT', '/v1/roles/' . $new . '/privileges', ['changed' => null, 'force' => true, 'resources' => [], 'privileges' => [$this->privilege('usermanager', 'read')[1]]]);
        static::assertSame([$this->privilege('usermanager', 'read')], $this->rules($new));
    }

    public function testAnAdministratorAlwaysRemains(): void
    {
        $this->signIn();
        $this->confirmPassword();
        $role = $this->requestJson(201, 'POST', '/v1/roles', ['name' => 'n5 Leitung', 'admin' => true])['id'];
        $user = $this->createBackendUser('n5_admin', 'n5-test-secret', $role);
        $this->connection()->executeStatement('UPDATE s_core_auth SET active = 0 WHERE id <> ? AND username <> ?', [$user, 'demo']);
        // The signed-in administrator belongs to a deactivated role now, so only the new role counts
        $disabled = $this->createBackendRole([]);
        $this->connection()->insert('s_core_acl_roles', ['roleID' => $disabled, 'resourceID' => null, 'privilegeID' => null]);
        $this->connection()->update('s_core_auth_roles', ['enabled' => 0, 'admin' => 1], ['id' => $disabled]);
        $this->connection()->update('s_core_auth', ['roleID' => $disabled], ['username' => 'demo']);

        foreach (['enabled' => false, 'admin' => false] as $field => $value) {
            static::assertSame('last_admin', $this->requestJson(409, 'PUT', '/v1/roles/' . $role, ['changed' => null, 'force' => true, $field => $value])['code'], $field);
        }
        static::assertSame([1, 1], array_map(intval(...), (array) $this->connection()->fetchNumeric('SELECT enabled, admin FROM s_core_auth_roles WHERE id = ?', [$role])));
        static::assertCount(1, $this->rules($role));
        static::assertSame('own_role', $this->requestJson(409, 'PUT', '/v1/roles/' . $disabled, ['changed' => null, 'force' => true, 'enabled' => false])['code']);
    }

    public function testCriticalChangesEndTheSessionsOfTheRole(): void
    {
        $role = $this->createBackendRole(['customer' => ['read']]);
        $user = $this->createBackendUser('n5_target', 'n5-test-secret', $role);
        $other = $this->createBackendUser('n5_other', 'n5-test-secret', $this->createBackendRole([]));
        $this->signIn();
        $this->confirmPassword();
        foreach ([
            [['description' => 'Neu'], false],
            [['name' => 'n5 neu'], true],
            [['enabled' => false], true],
            [['admin' => true], true],
        ] as [$change, $ends]) {
            $this->connection()->executeStatement("UPDATE s_core_auth SET sessionID = 'n5-session' WHERE id IN (?, ?)", [$user, $other]);
            $this->requestJson(200, 'PUT', '/v1/roles/' . $role, ['changed' => null, 'force' => true] + $change);
            static::assertSame($ends ? null : 'n5-session', $this->connection()->fetchOne('SELECT sessionID FROM s_core_auth WHERE id = ?', [$user]), (string) json_encode($change));
            static::assertSame('n5-session', $this->connection()->fetchOne('SELECT sessionID FROM s_core_auth WHERE id = ?', [$other]));
        }
        static::assertTrue($this->requestJson(200, 'GET', '/v1/roles/' . $role)['administrator']);
        $this->requestJson(200, 'PUT', '/v1/roles/' . $role, ['changed' => null, 'force' => true, 'admin' => false]);
        // The single rights are still there
        static::assertSame([$this->privilege('customer', 'read')], $this->rules($role));
    }

    public function testRights(): void
    {
        $role = $this->createBackendRole([]);
        [$customer, $read] = $this->privilege('customer', 'read');
        [, $update] = $this->privilege('customer', 'update');
        [$article] = $this->privilege('article', 'read');
        // A rule for a privilege of all areas is kept; the page only reports it
        $this->connection()->insert('s_core_acl_roles', ['roleID' => $role, 'resourceID' => null, 'privilegeID' => $read]);
        $this->connection()->executeStatement('DELETE FROM s_core_acl_privilege_requirements WHERE privilege_id = ?', [$update]);
        $this->connection()->insert('s_core_acl_privilege_requirements', ['privilege_id' => $update, 'required_privilege_id' => $read]);
        $this->signIn();
        $this->confirmPassword();

        $path = '/v1/roles/' . $role . '/privileges';
        $rights = $this->requestJson(200, 'GET', $path);
        static::assertSame([1, true, false], [$rights['otherRules'], $rights['editable'], $rights['administrator']]);
        $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $rights['changed'], 'resources' => [$article], 'privileges' => [$update]]);
        static::assertContains($read, $saved['added']);
        $areas = array_column($saved['resources'], null, 'name');
        static::assertTrue($areas['article']['granted']);
        $customerRights = array_column($areas['customer']['privileges'], null, 'name');
        static::assertSame([true, true, false], [$customerRights['update']['granted'], $customerRights['read']['granted'], $customerRights['delete']['granted']]);
        static::assertContains($read, $customerRights['update']['requires']);
        $rules = $this->rules($role);
        static::assertContains([$article, null], $rules, 'the whole area stays one rule');
        static::assertContains([null, $read], $rules);
        static::assertContains([$customer, $update], $rules);

        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $rights['changed'], 'resources' => [], 'privileges' => []])['code']);
        $this->requestJson(422, 'PUT', $path, ['changed' => $saved['changed'], 'resources' => [], 'privileges' => [999999]]);
        $this->requestJson(400, 'PUT', $path, ['changed' => $saved['changed'], 'resources' => ['1'], 'privileges' => []]);

        // The new rights count with the next request, without a new sign-in
        $this->requestJson(200, 'PUT', $path, ['changed' => $saved['changed'], 'resources' => [], 'privileges' => []]);
        static::assertSame([[null, $read]], $this->rules($role));
    }

    public function testInheritedRightsAreShown(): void
    {
        $parent = $this->createBackendRole(['customer' => ['read']]);
        $child = $this->createBackendRole([]);
        $this->connection()->update('s_core_auth_roles', ['parentID' => $parent], ['id' => $child]);
        $this->signInWithPrivileges(self::MANAGE);
        $areas = array_column($this->requestJson(200, 'GET', '/v1/roles/' . $child . '/privileges')['resources'], null, 'name');
        $rights = array_column($areas['customer']['privileges'], null, 'name');
        static::assertSame([false, true, false], [$rights['read']['granted'], $rights['read']['inherited'], $rights['read']['grantable']]);
        static::assertTrue(array_column($areas['usermanager']['privileges'], 'grantable', 'name')['update']);
        static::assertFalse($this->requestJson(200, 'GET', '/v1/roles/' . $child)['editable'], 'inherited rights count');
    }

    /**
     * @return array{string, string}
     */
    private function usage(int $id): array
    {
        $answer = $this->requestJson(409, 'DELETE', '/v1/roles/' . $id);

        return [$answer['code'], $answer['usages'][0]['type']];
    }

    /**
     * @return array{int, int} ids of the resource and the privilege
     */
    private function privilege(string $resource, string $privilege): array
    {
        $row = $this->connection()->fetchNumeric(
            'SELECT r.id, p.id FROM s_core_acl_resources r INNER JOIN s_core_acl_privileges p ON p.resourceID = r.id WHERE r.name = ? AND p.name = ?',
            [$resource, $privilege]
        );
        static::assertIsArray($row);

        return [(int) $row[0], (int) $row[1]];
    }

    /**
     * @return list<array{int|null, int|null}>
     */
    private function rules(int $roleId): array
    {
        return array_map(
            static fn (array $row): array => [$row['resourceID'] !== null ? (int) $row['resourceID'] : null, $row['privilegeID'] !== null ? (int) $row['privilegeID'] : null],
            $this->connection()->fetchAllAssociative('SELECT resourceID, privilegeID FROM s_core_acl_roles WHERE roleID = ? ORDER BY resourceID, privilegeID', [$roleId])
        );
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
