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
use Migrations_Migration3234;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3234Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const FORMER = 's:2:"SW";';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3234-article-number-prefix.php';
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testOnlyNewShopsGetTheNewPrefix(): void
    {
        foreach ([['install', self::FORMER, 's:2:"NV";'], ['update', self::FORMER, self::FORMER], ['install', 's:2:"AB";', 's:2:"AB";']] as [$mode, $before, $after]) {
            $this->connection->executeStatement("UPDATE s_core_config_elements SET value = ? WHERE name = 'backendAutoOrderNumberPrefix'", [$before]);
            $migration = $this->getMigration($this->createPDOConnection(), 3234);
            static::assertInstanceOf(Migrations_Migration3234::class, $migration);
            $migration->up($mode);
            foreach ($migration->getSql() as $sql) {
                $this->connection->executeStatement($sql);
            }
            static::assertSame([$after], $this->connection->fetchFirstColumn("SELECT value FROM s_core_config_elements WHERE name = 'backendAutoOrderNumberPrefix'"));
        }
    }
}
