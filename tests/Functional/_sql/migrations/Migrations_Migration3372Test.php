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

use Migrations_Migration3372;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3372Test extends TestCase
{
    use ContainerTrait;

    public function testAddsTheTableOnlyOnce(): void
    {
        require_once __DIR__ . '/../../../../_sql/migrations/3372-background-run-starts.php';
        $connection = $this->getContainer()->get('dbal_connection');
        $migration = new Migrations_Migration3372(static::createStub(PDO::class));
        $migration->up('update');
        static::assertCount(1, $migration->getSql());
        foreach ($migration->getSql() as $sql) {
            $connection->executeStatement($sql);
        }
        static::assertContains('starts', $connection->fetchFirstColumn('SHOW COLUMNS FROM s_nuevo5_background_run_starts'));
    }
}
