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

use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3348Test extends TestCase
{
    use MigrationTestTrait;

    public function testAddsNothingTwice(): void
    {
        $connection = $this->createPDOConnection();
        $migration = $this->getMigration($connection, 3348);
        $migration->up(AbstractMigration::MODUS_UPDATE);
        static::assertCount(1, $migration->getSql());
        static::assertStringStartsWith('CREATE TABLE IF NOT EXISTS `s_nuevo5_demo_records`', $migration->getSql()[0]);
        $connection->exec($migration->getSql()[0]);

        $key = $connection->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_demo_records' AND COLUMN_KEY = 'PRI'");
        static::assertNotFalse($key);
        static::assertSame('record_table,record_id', $key->fetchColumn());

        $nullable = $connection->query("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_maintenance_runs' AND COLUMN_NAME = 'notes'");
        static::assertNotFalse($nullable);
        static::assertSame('YES', $nullable->fetchColumn());
    }
}
