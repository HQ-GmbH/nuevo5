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

namespace Shopware\Tests\Functional\Components\Acl;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Acl\AclRemover;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Shopware\Bundle\ContentTypeBundle\Services\AclSynchronizerInterface;
use Shopware\Models\User\Privilege;
use Shopware\Models\User\Resource as UserResource;
use Shopware\Models\User\Role;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Acl;

/**
 * Removing rights that roles use: assignments and requirements go with them, rights of other resources stay.
 */
class AclRemovalTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const REMOVED = 'n5removed';
    private const KEPT = 'n5kept';

    private Connection $connection;

    /**
     * @var array<string, int>
     */
    private array $ids;

    private int $roleId;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        foreach ([self::REMOVED, self::KEPT] as $resource) {
            $this->createResource($resource);
        }
        $this->roleId = $this->createRole();
        foreach ([self::REMOVED, self::KEPT] as $resource) {
            foreach (['read', 'edit'] as $privilege) {
                $this->connection->insert('s_core_acl_roles', ['roleID' => $this->roleId, 'resourceID' => $this->ids[$resource], 'privilegeID' => $this->ids[$resource . ':' . $privilege]]);
            }
        }
        // The whole resource
        $this->connection->insert('s_core_acl_roles', ['roleID' => $this->roleId, 'resourceID' => $this->ids[self::REMOVED], 'privilegeID' => null]);
        // Of a role that no longer exists
        $this->connection->insert('s_core_acl_roles', ['roleID' => 987654, 'resourceID' => $this->ids[self::REMOVED], 'privilegeID' => $this->ids[self::REMOVED . ':read']]);
        foreach ([
            [self::REMOVED . ':edit', self::REMOVED . ':read'],
            [self::REMOVED . ':edit', self::KEPT . ':read'],
            [self::KEPT . ':edit', self::REMOVED . ':read'],
            [self::KEPT . ':edit', self::KEPT . ':read'],
        ] as [$privilege, $required]) {
            $this->connection->insert('s_core_acl_privilege_requirements', ['privilege_id' => $this->ids[$privilege], 'required_privilege_id' => $this->ids[$required]]);
        }
    }

    protected function tearDown(): void
    {
        $this->getContainer()->reset('acl');
    }

    public function testResourcesWithTheSameNameDoNotStopTheBackend(): void
    {
        $this->connection->insert('s_core_acl_resources', ['name' => self::KEPT]);
        $this->getContainer()->get('models')->clear();
        $acl = new Shopware_Components_Acl($this->getContainer()->get('models'));

        $role = $this->getContainer()->get('models')->find(Role::class, $this->roleId);
        static::assertInstanceOf(Role::class, $role);
        static::assertTrue($acl->isAllowed($role, self::KEPT, 'read'));
    }

    /**
     * @param bool $loaded with roles, rules and requirements in the entity manager, as in every backend request
     */
    #[TestWith([true])]
    #[TestWith([false])]
    public function testResourceThatRolesUse(bool $loaded): void
    {
        $acl = $this->loadAcl($loaded);
        $menu = $this->connection->fetchAllAssociative('SELECT * FROM s_core_menu ORDER BY id');

        static::assertTrue($acl->deleteResource(self::REMOVED));

        $this->assertOnlyKeptRightsRemain();
        static::assertSame($menu, $this->connection->fetchAllAssociative('SELECT * FROM s_core_menu ORDER BY id'));
        $this->assertEntityManagerWorks();
        static::assertFalse($acl->deleteResource(self::REMOVED));
    }

    public function testResourceCanBeCreatedAgain(): void
    {
        $acl = $this->loadAcl(true);
        $acl->deleteResource(self::REMOVED);
        $acl->createResource(self::REMOVED, ['read']);

        static::assertTrue($acl->hasResourceInDatabase(self::REMOVED));
        // Nobody gets the new right by an old assignment
        static::assertSame([], $this->rightsOfRole(self::REMOVED));
    }

    public function testContentTypeThatRolesUse(): void
    {
        $this->loadAcl(true);

        $this->getContainer()->get(AclSynchronizerInterface::class)->remove(self::REMOVED);

        $this->assertOnlyKeptRightsRemain();
        $this->assertEntityManagerWorks();
    }

    public function testWidgetsOfAPluginThatRolesUse(): void
    {
        $widgets = (int) $this->connection->fetchOne("SELECT id FROM s_core_acl_resources WHERE name = 'widgets'");
        $this->connection->insert('s_core_acl_privileges', ['resourceID' => $widgets, 'name' => 'edit']);
        $privilege = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_core_acl_roles', ['roleID' => $this->roleId, 'resourceID' => $widgets, 'privilegeID' => $privilege]);
        $this->connection->insert('s_core_acl_privilege_requirements', ['privilege_id' => $privilege, 'required_privilege_id' => $this->ids[self::KEPT . ':read']]);
        // The widget has the name of a right of other resources
        $this->connection->insert('s_core_widgets', ['name' => 'edit', 'plugin_id' => 987654]);
        $widget = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_core_widget_views', ['widget_id' => $widget, 'auth_id' => 1, '`column`' => 0, 'position' => 0]);
        $others = 'SELECT id, resourceID, name FROM s_core_acl_privileges WHERE id <> ' . $privilege . ' ORDER BY id';
        $before = $this->connection->fetchAllAssociative($others);
        $this->loadAcl(true);

        $namespace = $this->getContainer()->get('plugins')->Backend();
        (new ReflectionMethod($namespace, 'removePluginWidgets'))->invoke($namespace, 987654);

        static::assertSame($before, $this->connection->fetchAllAssociative($others));
        static::assertSame(0, $this->countRows('s_core_acl_privileges', 'id', $privilege));
        static::assertSame(0, $this->countRows('s_core_acl_roles', 'privilegeID', $privilege));
        static::assertSame(0, $this->countRows('s_core_acl_privilege_requirements', 'privilege_id', $privilege));
        static::assertSame(0, $this->countRows('s_core_widgets', 'id', $widget));
        static::assertSame(0, $this->countRows('s_core_widget_views', 'widget_id', $widget));
        $this->assertEntityManagerWorks(2);
    }

    public function testPrivilegeWithoutItsResource(): void
    {
        $this->connection->delete('s_core_acl_resources', ['id' => $this->ids[self::REMOVED]]);
        $this->loadAcl(true);
        $models = $this->getContainer()->get('models');

        (new AclRemover($models))->removePrivileges($models->getRepository(Privilege::class)->findBy(['id' => $this->ids[self::REMOVED . ':read']]));

        static::assertSame(0, $this->countRows('s_core_acl_privileges', 'id', $this->ids[self::REMOVED . ':read']));
        static::assertSame(1, $this->countRows('s_core_acl_privileges', 'id', $this->ids[self::REMOVED . ':edit']));
        $this->assertEntityManagerWorks();
    }

    public function testAssignmentWithoutItsRole(): void
    {
        $this->connection->insert('s_core_acl_roles', ['roleID' => 987654, 'resourceID' => null, 'privilegeID' => null]);
        $acl = $this->loadAcl(true);

        static::assertFalse($acl->isAllowed($this->roleName($this->roleId), 'config', 'delete'));
    }

    /**
     * Assignments whose right no longer exists are skipped.
     */
    #[TestWith(['privilege'])]
    #[TestWith(['resource'])]
    #[TestWith(['both'])]
    public function testAssignmentWithoutItsRight(string $missing): void
    {
        $this->connection->delete('s_core_acl_roles', ['roleID' => $this->roleId]);
        $this->connection->insert('s_core_acl_roles', [
            'roleID' => $this->roleId,
            'resourceID' => $missing === 'privilege' ? $this->ids[self::KEPT] : 987654,
            'privilegeID' => $missing === 'resource' ? $this->ids[self::KEPT . ':read'] : 987654,
        ]);

        $acl = $this->loadAcl(true);

        $role = $this->roleName($this->roleId);
        static::assertFalse($acl->isAllowed($role, self::KEPT, 'read'));
        static::assertFalse($acl->isAllowed($role, self::KEPT, 'edit'));
        static::assertFalse($acl->isAllowed($role, 'config', 'delete'));
    }

    public function testRoleWithAMissingParentKeepsItsOwnRights(): void
    {
        $this->connection->update('s_core_auth_roles', ['parentID' => 987654], ['id' => $this->roleId]);

        $acl = $this->loadAcl(true);

        static::assertTrue($acl->isAllowed($this->roleName($this->roleId), self::KEPT, 'read'));
        static::assertFalse($acl->isAllowed($this->roleName($this->roleId), 'config', 'delete'));
    }

    public function testRoleInheritsFromNewerRoles(): void
    {
        $parent = $this->createRole();
        $grandparent = $this->createRole();
        $this->connection->insert('s_core_acl_roles', ['roleID' => $grandparent, 'resourceID' => $this->ids[self::KEPT], 'privilegeID' => null]);
        $this->connection->delete('s_core_acl_roles', ['roleID' => $this->roleId]);
        $this->connection->update('s_core_auth_roles', ['parentID' => $parent], ['id' => $this->roleId]);
        $this->connection->update('s_core_auth_roles', ['parentID' => $grandparent], ['id' => $parent]);

        $acl = $this->loadAcl(true);

        static::assertTrue($acl->isAllowed($this->roleName($this->roleId), self::KEPT, 'edit'));
        static::assertFalse($acl->isAllowed($this->roleName($this->roleId), self::REMOVED, 'edit'));
    }

    private function loadAcl(bool $loaded): Shopware_Components_Acl
    {
        $models = $this->getContainer()->get('models');
        $models->clear();
        $acl = new Shopware_Components_Acl($models);
        if (!$loaded) {
            $models->clear();

            return $acl;
        }
        foreach ($models->getRepository(Role::class)->findAll() as $role) {
            $role->getRules()->toArray();
        }
        foreach ($models->getRepository(UserResource::class)->findAll() as $resource) {
            foreach ($resource->getPrivileges() as $privilege) {
                $privilege->getRequirements()->toArray();
            }
        }

        return $acl;
    }

    private function assertOnlyKeptRightsRemain(): void
    {
        $removed = $this->ids[self::REMOVED];
        static::assertSame(0, $this->countRows('s_core_acl_resources', 'id', $removed));
        static::assertSame(0, $this->countRows('s_core_acl_privileges', 'resourceID', $removed));
        static::assertSame(0, $this->countRows('s_core_acl_roles', 'resourceID', $removed));
        foreach (['read', 'edit'] as $name) {
            static::assertSame(0, $this->countRows('s_core_acl_roles', 'privilegeID', $this->ids[self::REMOVED . ':' . $name]));
            static::assertSame(0, $this->countRows('s_core_acl_privilege_requirements', 'required_privilege_id', $this->ids[self::REMOVED . ':' . $name]));
            static::assertSame(0, $this->countRows('s_core_acl_privilege_requirements', 'privilege_id', $this->ids[self::REMOVED . ':' . $name]));
        }

        static::assertSame(['edit', 'read'], $this->rightsOfRole(self::KEPT));
        static::assertSame(1, $this->countRows('s_core_acl_privilege_requirements', 'privilege_id', $this->ids[self::KEPT . ':edit']));
        static::assertSame(2, $this->countRows('s_core_acl_privileges', 'resourceID', $this->ids[self::KEPT]));
    }

    /**
     * A plugin or the plugin manager saves something afterwards in the same request.
     */
    private function assertEntityManagerWorks(int $requirements = 1): void
    {
        $models = $this->getContainer()->get('models');
        $role = $models->find(Role::class, $this->roleId);
        static::assertInstanceOf(Role::class, $role);
        $role->setDescription('changed');
        $kept = $models->find(Privilege::class, $this->ids[self::KEPT . ':edit']);
        static::assertInstanceOf(Privilege::class, $kept);
        static::assertCount($requirements, $kept->getRequirements());
        $models->flush();

        static::assertTrue($models->isOpen());
        static::assertSame('changed', $this->connection->fetchOne('SELECT description FROM s_core_auth_roles WHERE id = ?', [$this->roleId]));
    }

    private function createRole(): int
    {
        $this->connection->insert('s_core_auth_roles', ['name' => 'n5_' . bin2hex(random_bytes(6)), 'description' => 'test', 'source' => 'custom', 'enabled' => 1, 'admin' => 0]);

        return (int) $this->connection->lastInsertId();
    }

    private function roleName(int $id): string
    {
        return (string) $this->connection->fetchOne('SELECT name FROM s_core_auth_roles WHERE id = ?', [$id]);
    }

    private function createResource(string $name): void
    {
        $this->connection->insert('s_core_acl_resources', ['name' => $name]);
        $this->ids[$name] = (int) $this->connection->lastInsertId();
        foreach (['read', 'edit'] as $privilege) {
            $this->connection->insert('s_core_acl_privileges', ['resourceID' => $this->ids[$name], 'name' => $privilege]);
            $this->ids[$name . ':' . $privilege] = (int) $this->connection->lastInsertId();
        }
    }

    /**
     * @return list<string>
     */
    private function rightsOfRole(string $resource): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn(
            'SELECT p.name FROM s_core_acl_roles a
             INNER JOIN s_core_acl_resources r ON r.id = a.resourceID
             INNER JOIN s_core_acl_privileges p ON p.id = a.privilegeID
             WHERE a.roleID = ? AND r.name = ? ORDER BY p.name',
            [$this->roleId, $resource]
        ));
    }

    private function countRows(string $table, string $column, int $value): int
    {
        return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $table, $column), [$value]);
    }
}
