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

use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3386Test extends TestCase
{
    use MigrationTestTrait;

    private PDO $connection;

    protected function setUp(): void
    {
        $this->connection = $this->createPDOConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
    }

    public function testOnlyNewShopsDivideTheTax(): void
    {
        $this->connection->exec("UPDATE `s_core_config_elements` SET `value` = 'b:0;' WHERE `name` = 'proportionalTaxCalculation'");
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        static::assertSame('b:0;', $this->stored(), 'existing shops stay as they are');

        $this->migrate(AbstractMigration::MODUS_INSTALL);
        static::assertSame('b:1;', $this->stored());
    }

    private function stored(): string
    {
        $result = $this->connection->query("SELECT `value` FROM `s_core_config_elements` WHERE `name` = 'proportionalTaxCalculation'");
        static::assertNotFalse($result);

        return (string) $result->fetchColumn();
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(string $modus): void
    {
        $migration = $this->getMigration($this->connection, 3386);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            $this->connection->exec($sql);
        }
    }
}
