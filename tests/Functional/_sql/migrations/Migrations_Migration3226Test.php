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

namespace Shopware\Tests\Functional\_sql\migrations;

use Doctrine\DBAL\Connection;
use Migrations_Migration3226;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3226Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3226;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3226-export-rights.php';
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testRolesKeepWhatTheyCouldAndLoseWhatTheyDoNotNeed(): void
    {
        $this->removeExportPrivileges();
        $all = ['read', 'create', 'update', 'delete'];
        $given = ['productstream' => $all, 'property' => $all];
        $customers = $this->createRole(['customer' => ['read']] + $given);
        $orders = $this->createRole(['order' => ['read', 'update']]);
        $cancelled = $this->createRole(['canceledorder' => ['read', 'delete']]);
        $cancelledMails = $this->createRole(['canceledorder' => ['update']]);
        $articles = $this->createRole(['article' => ['read']] + $given);
        $categories = $this->createRole(['category' => [null]] + $given);
        $changed = $this->createRole(['overview' => ['read'], 'productstream' => ['read'], 'property' => $all]);
        $wholeResource = $this->createRole(['customer' => [null]]);
        $admin = $this->createRole([]);
        $this->connection->insert('s_core_acl_roles', ['roleID' => $admin, 'resourceID' => null, 'privilegeID' => null]);

        $this->runMigration();

        $catalog = [];
        foreach ($given as $resource => $names) {
            foreach ($names as $name) {
                $catalog[] = $resource . '/' . $name;
            }
        }
        $expected = [
            [$customers, ['customer/export', 'customer/read']],
            [$orders, ['order/export', 'order/read', 'order/update']],
            [$cancelled, ['canceledorder/delete', 'canceledorder/export', 'canceledorder/read']],
            [$cancelledMails, ['canceledorder/update']],
            [$articles, ['article/read', ...$catalog]],
            [$categories, ['category/', ...$catalog]],
            [$changed, ['overview/read', 'productstream/read']],
            [$wholeResource, ['customer/']],
            [$admin, ['/']],
        ];
        foreach ($expected as [$role, $rights]) {
            static::assertEqualsCanonicalizing($rights, $this->rightsOf($role));
        }

        // A second run changes nothing, whatever the operator set in the meantime
        $this->grant($customers, $given);
        $new = $this->createRole(['customer' => ['read']]);
        $this->runMigration();
        static::assertEqualsCanonicalizing(['customer/export', 'customer/read', ...$catalog], $this->rightsOf($customers));
        static::assertSame(['customer/read'], $this->rightsOf($new));
    }

    public function testExportRequiresTheRightToRead(): void
    {
        foreach (Migrations_Migration3226::EXPORT_OF as $resource) {
            static::assertSame(['read'], $this->connection->fetchFirstColumn(
                'SELECT required.name FROM s_core_acl_privilege_requirements AS requirement
                 INNER JOIN s_core_acl_privileges AS privilege ON privilege.id = requirement.privilege_id
                 INNER JOIN s_core_acl_resources AS resource ON resource.id = privilege.resourceID
                 INNER JOIN s_core_acl_privileges AS required ON required.id = requirement.required_privilege_id
                 WHERE resource.name = ? AND privilege.name = ?',
                [$resource, 'export']
            ), $resource);
        }
    }

    private function runMigration(): void
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3226::class, $migration);
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    private function removeExportPrivileges(): void
    {
        foreach (Migrations_Migration3226::EXPORT_OF as $resource) {
            [, $id] = $this->ids($resource, 'export');
            $this->connection->executeStatement('DELETE FROM s_core_acl_privilege_requirements WHERE privilege_id = ?', [$id]);
            $this->connection->delete('s_core_acl_roles', ['privilegeID' => $id]);
            $this->connection->delete('s_core_acl_privileges', ['id' => $id]);
        }
    }

    /**
     * @param array<string, list<string|null>> $rights privileges by resource, null: all of the resource
     */
    private function createRole(array $rights): int
    {
        $this->connection->insert('s_core_auth_roles', [
            'name' => 'n5_migration_' . bin2hex(random_bytes(6)),
            'description' => 'test',
            'source' => 'custom',
            'enabled' => 1,
            'admin' => 0,
        ]);
        $role = (int) $this->connection->lastInsertId();
        $this->grant($role, $rights);

        return $role;
    }

    /**
     * @param array<string, list<string|null>> $rights
     */
    private function grant(int $role, array $rights): void
    {
        foreach ($rights as $resource => $names) {
            foreach ($names as $name) {
                [$resourceId, $privilegeId] = $this->ids($resource, $name ?? 'read');
                $this->connection->insert('s_core_acl_roles', ['roleID' => $role, 'resourceID' => $resourceId, 'privilegeID' => $name === null ? null : $privilegeId]);
            }
        }
    }

    /**
     * @return array{int, int} resource, privilege
     */
    private function ids(string $resource, string $privilege): array
    {
        $ids = $this->connection->fetchNumeric(
            'SELECT resource.id, privilege.id FROM s_core_acl_resources AS resource
             INNER JOIN s_core_acl_privileges AS privilege ON privilege.resourceID = resource.id
             WHERE resource.name = ? AND privilege.name = ?',
            [$resource, $privilege]
        );
        static::assertIsArray($ids, $resource . '/' . $privilege);

        return [(int) $ids[0], (int) $ids[1]];
    }

    /**
     * @return list<string> resource/privilege; without privilege: all of the resource
     */
    private function rightsOf(int $role): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn(
            "SELECT CONCAT(COALESCE(resource.name, ''), '/', COALESCE(privilege.name, '')) FROM s_core_acl_roles AS role
             LEFT JOIN s_core_acl_resources AS resource ON resource.id = role.resourceID
             LEFT JOIN s_core_acl_privileges AS privilege ON privilege.id = role.privilegeID
             WHERE role.roleID = ?",
            [$role]
        ));
    }
}
