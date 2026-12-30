<?php

declare(strict_types=1);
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

use PDO;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3342Test extends TestCase
{
    use MigrationTestTrait;

    private const VALUE = "SELECT `value` FROM `s_core_config_elements` WHERE `name` = 'nuevo5RestApiDigest'";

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

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    #[TestWith([AbstractMigration::MODUS_INSTALL, null, 'b:0;'])]
    #[TestWith([AbstractMigration::MODUS_INSTALL, 'n5-key', 'b:0;'])]
    #[TestWith([AbstractMigration::MODUS_UPDATE, null, 'b:0;'])]
    #[TestWith([AbstractMigration::MODUS_UPDATE, '', 'b:0;'])]
    #[TestWith([AbstractMigration::MODUS_UPDATE, 'n5-key', 'b:1;'])]
    public function testDigestStaysOnOnlyForExistingShopsWithAnApiKey(string $modus, ?string $apiKey, string $expected): void
    {
        $this->connection->exec("DELETE v FROM `s_core_config_values` v INNER JOIN `s_core_config_elements` e ON e.`id` = v.`element_id` WHERE e.`name` = 'nuevo5RestApiDigest'");
        $this->connection->exec("DELETE t FROM `s_core_config_element_translations` t INNER JOIN `s_core_config_elements` e ON e.`id` = t.`element_id` WHERE e.`name` = 'nuevo5RestApiDigest'");
        $this->connection->exec("DELETE FROM `s_core_config_elements` WHERE `name` = 'nuevo5RestApiDigest'");
        $this->connection->exec('UPDATE `s_core_auth` SET `apiKey` = NULL');
        if ($apiKey !== null) {
            $this->connection->exec(\sprintf('UPDATE `s_core_auth` SET `apiKey` = %s ORDER BY `id` LIMIT 1', $this->connection->quote($apiKey)));
        }
        $this->migrate($modus);
        static::assertSame([$expected], $this->column(self::VALUE));
        static::assertCount(1, $this->column("SELECT t.`label` FROM `s_core_config_element_translations` t INNER JOIN `s_core_config_elements` e ON e.`id` = t.`element_id` WHERE e.`name` = 'nuevo5RestApiDigest'"));

        // Repeating it keeps the setting as it is
        $this->connection->exec('UPDATE `s_core_auth` SET `apiKey` = NULL');
        $this->migrate($modus);
        static::assertSame([$expected], $this->column(self::VALUE));
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(string $modus): void
    {
        $migration = $this->getMigration($this->connection, 3342);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            $this->connection->exec($sql);
        }
    }

    /**
     * @return list<string>
     */
    private function column(string $query): array
    {
        $result = $this->connection->query($query);
        static::assertNotFalse($result);

        return array_values(array_map(\strval(...), $result->fetchAll(PDO::FETCH_COLUMN)));
    }
}
