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
use Migrations_Migration3343;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3343Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3343;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3343-document-lock-and-log.php';
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    /**
     * New shops, updates and shops that move from Shopware 5 run the same; a second run keeps what the operator set.
     */
    public function testBothModesAndASecondRun(): void
    {
        $range = (int) $this->connection->fetchOne("SELECT number FROM s_order_number WHERE name = 'doc_3'");
        foreach (['install', 'update'] as $mode) {
            $this->removeSetting();
            $this->connection->executeStatement("DELETE FROM s_order_number WHERE name = 'doc_3'");
            $this->runMigration($mode);
            static::assertSame(['i:10;', 'Log', 1], $this->setting(), $mode);
            static::assertSame(40000, (int) $this->connection->fetchOne("SELECT number FROM s_order_number WHERE name = 'doc_3'"));
        }
        $this->connection->executeStatement("UPDATE s_order_number SET number = 41234 WHERE name = 'doc_3'");
        $id = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [Migrations_Migration3343::SETTING]);
        $this->connection->insert('s_core_config_values', ['element_id' => $id, 'shop_id' => 1, 'value' => 'i:12;']);
        $this->runMigration('update');
        static::assertSame(['i:10;', 'Log', 1], $this->setting());
        static::assertSame('i:12;', $this->connection->fetchOne('SELECT value FROM s_core_config_values WHERE element_id = ?', [$id]));
        static::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_order_number WHERE name = 'doc_3'"));
        static::assertSame(41234, (int) $this->connection->fetchOne("SELECT number FROM s_order_number WHERE name = 'doc_3'"));
        static::assertGreaterThan(0, $range);
    }

    /**
     * @param 'install'|'update' $mode
     */
    private function runMigration(string $mode): void
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3343::class, $migration);
        $migration->up($mode);
        foreach ($migration->getSql() as $sql) {
            if (str_starts_with(ltrim($sql), 'CREATE TABLE')) {
                // Would end the transaction of the test; the tables were created by the installation
                static::assertStringContainsString('IF NOT EXISTS', $sql);
                continue;
            }
            $this->connection->executeStatement($sql);
        }
    }

    private function removeSetting(): void
    {
        $id = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [Migrations_Migration3343::SETTING]);
        $this->connection->delete('s_core_config_values', ['element_id' => $id]);
        $this->connection->delete('s_core_config_element_translations', ['element_id' => $id]);
        $this->connection->delete('s_core_config_elements', ['id' => $id]);
    }

    /**
     * @return array{string, string, int} default, form, number of English translations
     */
    private function setting(): array
    {
        $rows = $this->connection->fetchAllNumeric(
            "SELECT e.value, f.name, (SELECT COUNT(*) FROM s_core_config_element_translations t INNER JOIN s_core_locales l ON l.id = t.locale_id WHERE t.element_id = e.id AND l.locale = 'en_GB')
             FROM s_core_config_elements e INNER JOIN s_core_config_forms f ON f.id = e.form_id WHERE e.name = ?",
            [Migrations_Migration3343::SETTING]
        );
        static::assertCount(1, $rows);

        return [(string) $rows[0][0], (string) $rows[0][1], (int) $rows[0][2]];
    }
}
