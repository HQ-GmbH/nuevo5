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

/**
 * Works on temporary tables with the names of the real ones: changing them does not end a transaction, and the database of
 * the tests stays as it is.
 */
class Migrations_Migration3350Test extends TestCase
{
    use MigrationTestTrait;

    private PDO $connection;

    protected function setUp(): void
    {
        $this->connection = $this->createPDOConnection();
    }

    public function testAddsTheAssignmentAndCanBeRepeated(): void
    {
        $this->connection->exec('CREATE TEMPORARY TABLE `s_nuevo5_withdrawal` (`id` INT NOT NULL, `order_id` INT NULL)');
        $this->connection->exec('INSERT INTO `s_nuevo5_withdrawal` VALUES (1, 5), (2, NULL)');
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        static::assertSame([null, null], $this->column('SELECT `assigned_at` FROM `s_nuevo5_withdrawal`'));

        $this->connection->exec("UPDATE `s_nuevo5_withdrawal` SET `assigned_at` = '2026-12-31 10:00:00', `assigned_by` = 'Demo' WHERE `id` = 2");
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        static::assertSame([null, 'Demo'], $this->column('SELECT `assigned_by` FROM `s_nuevo5_withdrawal` ORDER BY `id`'));
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(string $modus): void
    {
        $migration = $this->getMigration($this->connection, 3350);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            $this->connection->exec($sql);
        }
    }

    /**
     * @return list<string|null>
     */
    private function column(string $query): array
    {
        $result = $this->connection->query($query);
        static::assertNotFalse($result);

        return array_values(array_map(static fn (mixed $value): ?string => $value === null ? null : (string) $value, $result->fetchAll(PDO::FETCH_COLUMN)));
    }
}
