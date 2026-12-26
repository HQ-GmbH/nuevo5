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
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3340Test extends TestCase
{
    use MigrationTestTrait;

    private const VALUE = "SELECT `value` FROM `s_core_config_elements` WHERE `name` = 'nuevo5PageHeadline'";
    private const YEAR = "FROM `s_core_snippets` WHERE `namespace` = 'frontend/index/header' AND `name` = 'IndexMetaCopyrightYear' ORDER BY `id`";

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

    public function testHeadlineIsOnForNewShopsAndOffForExistingOnes(): void
    {
        foreach ([AbstractMigration::MODUS_INSTALL => 'b:1;', AbstractMigration::MODUS_UPDATE => 'b:0;'] as $modus => $value) {
            $this->connection->exec("DELETE t FROM `s_core_config_element_translations` t INNER JOIN `s_core_config_elements` e ON e.`id` = t.`element_id` WHERE e.`name` = 'nuevo5PageHeadline'");
            $this->connection->exec("DELETE FROM `s_core_config_elements` WHERE `name` = 'nuevo5PageHeadline'");
            $this->migrate(3340, $modus);
            $this->migrate(3340, $modus);

            static::assertSame([$value], $this->column(self::VALUE));
            static::assertCount(1, $this->column("SELECT t.`label` FROM `s_core_config_element_translations` t INNER JOIN `s_core_config_elements` e ON e.`id` = t.`element_id` WHERE e.`name` = 'nuevo5PageHeadline'"));
        }

        // The value of an existing setting stays
        $this->connection->exec("UPDATE `s_core_config_elements` SET `value` = 'b:1;' WHERE `name` = 'nuevo5PageHeadline'");
        $this->migrate(3340, AbstractMigration::MODUS_UPDATE);
        static::assertSame(['b:1;'], $this->column(self::VALUE));
    }

    public function testOnlyTheDeliveredYearIsRemoved(): void
    {
        $this->connection->exec("DELETE FROM `s_core_snippets` WHERE `namespace` = 'frontend/index/header' AND `name` = 'IndexMetaCopyrightYear'");
        $this->connection->exec("INSERT INTO `s_core_snippets` (`namespace`, `shopID`, `localeID`, `name`, `value`, `dirty`) VALUES
            ('frontend/index/header', 1, 1, 'IndexMetaCopyrightYear', '2014', 0),
            ('frontend/index/header', 1, 2, 'IndexMetaCopyrightYear', '2014', 1),
            ('frontend/index/header', 1, 3, 'IndexMetaCopyrightYear', '2020', 0)");
        $this->migrate(3341, AbstractMigration::MODUS_UPDATE);

        static::assertSame(['{$smarty.now|date_format:\'%Y\'}', '2014', '2020'], $this->column('SELECT `value` ' . self::YEAR));
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(int $number, string $modus): void
    {
        $migration = $this->getMigration($this->connection, $number);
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
