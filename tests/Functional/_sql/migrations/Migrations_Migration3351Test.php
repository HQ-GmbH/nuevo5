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
class Migrations_Migration3351Test extends TestCase
{
    use MigrationTestTrait;

    private PDO $connection;

    protected function setUp(): void
    {
        $this->connection = $this->createPDOConnection();
    }

    /**
     * Existing newsletters stay as they are, new ones only go to confirmed addresses, whoever creates them.
     */
    public function testOnlyNewNewslettersAreLimited(): void
    {
        $this->connection->exec('CREATE TEMPORARY TABLE `s_campaigns_mailings` (`id` INT NOT NULL)');
        $this->connection->exec('INSERT INTO `s_campaigns_mailings` (`id`) VALUES (1)');
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        $this->connection->exec('INSERT INTO `s_campaigns_mailings` (`id`) VALUES (2)');
        static::assertSame(['0', '1'], $this->values());

        // Repeating it changes no newsletter
        $this->connection->exec('INSERT INTO `s_campaigns_mailings` (`id`, `nuevo5_confirmed_only`) VALUES (3, 0)');
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        $this->connection->exec('INSERT INTO `s_campaigns_mailings` (`id`) VALUES (4)');
        static::assertSame(['0', '1', '0', '1'], $this->values());
    }

    /**
     * @return list<string|null>
     */
    private function values(): array
    {
        return $this->column('SELECT `nuevo5_confirmed_only` FROM `s_campaigns_mailings` ORDER BY `id`');
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(string $modus): void
    {
        $migration = $this->getMigration($this->connection, 3351);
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
