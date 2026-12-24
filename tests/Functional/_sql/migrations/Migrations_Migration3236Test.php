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
use Migrations_Migration3236;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3236Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../../../_sql/migrations/3236-webhooks.php';
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testPrivilegesAndSettingOff(): void
    {
        static::assertSame(array_keys(Migrations_Migration3236::PRIVILEGES), $this->connection->fetchFirstColumn(
            "SELECT p.name FROM s_core_acl_privileges p INNER JOIN s_core_acl_resources r ON r.id = p.resourceID WHERE r.name = 'webhooks' ORDER BY p.id"
        ));
        static::assertSame(3, (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM s_core_acl_privilege_requirements q INNER JOIN s_core_acl_privileges p ON p.id = q.privilege_id INNER JOIN s_core_acl_resources r ON r.id = p.resourceID WHERE r.name = 'webhooks'"
        ));
        static::assertSame(['b:0;'], $this->connection->fetchFirstColumn("SELECT value FROM s_core_config_elements WHERE name = 'nuevo5Webhooks'"));
    }

    /**
     * Without the tables: creating them would end the transaction of the test.
     */
    public function testRepeatingChangesNothing(): void
    {
        foreach (['install', 'update'] as $mode) {
            $before = $this->rows();
            $migration = $this->getMigration($this->createPDOConnection(), 3236);
            $migration->up($mode);
            $tables = 0;
            foreach ($migration->getSql() as $sql) {
                if (str_starts_with(ltrim($sql), 'CREATE TABLE')) {
                    static::assertStringContainsString('IF NOT EXISTS', $sql);
                    ++$tables;
                } else {
                    $this->connection->executeStatement($sql);
                }
            }
            static::assertSame([4, $before], [$tables, $this->rows()]);
        }
    }

    /**
     * @return list<int>
     */
    private function rows(): array
    {
        return array_map(
            fn (string $table): int => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table),
            ['s_core_acl_resources', 's_core_acl_privileges', 's_core_acl_privilege_requirements', 's_core_config_elements']
        );
    }
}
