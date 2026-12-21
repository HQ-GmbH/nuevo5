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

namespace Shopware\Tests\Functional\_sql\migrations;

use Doctrine\DBAL\Connection;
use Migrations_Migration3197;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3197Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3197;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3197-backend-access-rules.php';
    }

    public function testExistingRolesGetTheNewRightsOnce(): void
    {
        $this->removePrivileges();
        $reader = $this->createRole('canceledorder', 'read');
        $other = $this->createRole('overview', 'read');
        $admin = $this->createRole(null, null);

        $this->runMigration();

        $modules = [];
        foreach (['productstream', 'property'] as $resource) {
            foreach (['create', 'delete', 'read', 'update'] as $privilege) {
                $modules[] = $resource . '/' . $privilege;
            }
        }
        static::assertSame($modules, $this->newRightsOf($other));
        static::assertSame(['canceledorder/update', ...$modules], $this->newRightsOf($reader));
        static::assertSame([], $this->newRightsOf($admin));

        // A second run changes nothing, not even for roles whose rights were removed in the meantime.
        $this->getConnection()->delete('s_core_acl_roles', ['roleID' => $other]);
        $new = $this->createRole('overview', 'read');
        $this->runMigration();
        static::assertSame([], $this->newRightsOf($other));
        static::assertSame([], $this->newRightsOf($new));
    }

    public function testRightsToChangeRequireTheRightToRead(): void
    {
        foreach (Migrations_Migration3197::PRIVILEGES as $resource => $privileges) {
            foreach (array_diff($privileges, ['read']) as $privilege) {
                $required = $this->getConnection()->fetchFirstColumn(
                    'SELECT required.name FROM s_core_acl_privilege_requirements AS requirement
                     INNER JOIN s_core_acl_privileges AS privilege ON privilege.id = requirement.privilege_id
                     INNER JOIN s_core_acl_resources AS resource ON resource.id = privilege.resourceID
                     INNER JOIN s_core_acl_privileges AS required ON required.id = requirement.required_privilege_id
                     WHERE resource.name = ? AND privilege.name = ?',
                    [$resource, $privilege]
                );
                static::assertSame(['read'], $required, $resource . '/' . $privilege);
            }
        }
    }

    public function testSnippetsMatchTheIniFiles(): void
    {
        foreach (Migrations_Migration3197::SNIPPETS as $namespace => $snippets) {
            $ini = parse_ini_file(__DIR__ . '/../../../../snippets/' . $namespace . '.ini', true, INI_SCANNER_RAW);
            static::assertIsArray($ini);
            foreach ($snippets as $name => $values) {
                foreach ($values as $locale => $value) {
                    static::assertSame($value, $ini[$locale][$name], $name . ' ' . $locale);
                    static::assertSame($value, $this->getConnection()->fetchOne(
                        'SELECT s.`value` FROM s_core_snippets s JOIN s_core_locales l ON l.id = s.localeID
                         WHERE s.`namespace` = ? AND s.`name` = ? AND s.shopID = 1 AND l.locale = ?',
                        [$namespace, $name, $locale]
                    ), $name . ' ' . $locale);
                }
            }
        }
    }

    private function runMigration(): void
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3197::class, $migration);
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $this->getConnection()->executeStatement($sql);
        }
    }

    private function removePrivileges(): void
    {
        foreach (Migrations_Migration3197::PRIVILEGES as $resource => $privileges) {
            foreach ($privileges as $privilege) {
                $id = (int) $this->getConnection()->fetchOne(
                    'SELECT privilege.id FROM s_core_acl_privileges AS privilege
                     INNER JOIN s_core_acl_resources AS resource ON resource.id = privilege.resourceID
                     WHERE resource.name = ? AND privilege.name = ?',
                    [$resource, $privilege]
                );
                $this->getConnection()->executeStatement(
                    'DELETE FROM s_core_acl_privilege_requirements WHERE privilege_id = ? OR required_privilege_id = ?',
                    [$id, $id]
                );
                $this->getConnection()->delete('s_core_acl_roles', ['privilegeID' => $id]);
                $this->getConnection()->delete('s_core_acl_privileges', ['id' => $id]);
            }
        }
    }

    private function createRole(?string $resource, ?string $privilege): int
    {
        $connection = $this->getConnection();
        $connection->insert('s_core_auth_roles', [
            'name' => 'n5_migration_' . bin2hex(random_bytes(6)),
            'description' => 'test',
            'source' => 'custom',
            'enabled' => 1,
            'admin' => 0,
        ]);
        $roleId = (int) $connection->lastInsertId();
        $ids = [null, null];
        if ($resource !== null) {
            $ids = $connection->fetchNumeric(
                'SELECT resource.id, privilege.id FROM s_core_acl_resources AS resource
                 INNER JOIN s_core_acl_privileges AS privilege ON privilege.resourceID = resource.id
                 WHERE resource.name = ? AND privilege.name = ?',
                [$resource, $privilege]
            );
            static::assertIsArray($ids);
            $ids = array_map('\intval', $ids);
        }
        $connection->insert('s_core_acl_roles', ['roleID' => $roleId, 'resourceID' => $ids[0], 'privilegeID' => $ids[1]]);

        return $roleId;
    }

    /**
     * @return list<string> resource/privilege
     */
    private function newRightsOf(int $roleId): array
    {
        $rights = $this->getConnection()->fetchFirstColumn(
            "SELECT CONCAT(resource.name, '/', privilege.name) FROM s_core_acl_roles AS role
             INNER JOIN s_core_acl_resources AS resource ON resource.id = role.resourceID
             INNER JOIN s_core_acl_privileges AS privilege ON privilege.id = role.privilegeID
             WHERE role.roleID = ?",
            [$roleId]
        );
        $new = [];
        foreach (Migrations_Migration3197::PRIVILEGES as $resource => $privileges) {
            foreach ($privileges as $privilege) {
                if (\in_array($resource . '/' . $privilege, $rights, true)) {
                    $new[] = $resource . '/' . $privilege;
                }
            }
        }
        sort($new);

        return $new;
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
