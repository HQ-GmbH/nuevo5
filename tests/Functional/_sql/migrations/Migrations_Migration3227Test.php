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
use Migrations_Migration3227;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3227Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3227;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3227-export-log-retention.php';
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testNewShopsKeepTheEntriesForAYear(): void
    {
        $this->removeSetting();
        $this->runMigration('install');

        static::assertSame(['i:365;', null, 'Log'], $this->setting());
        static::assertSame(1, (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM s_core_config_element_translations t
             INNER JOIN s_core_config_elements e ON e.id = t.element_id
             INNER JOIN s_core_locales l ON l.id = t.locale_id
             WHERE e.name = ? AND l.locale = 'en_GB'",
            [Migrations_Migration3227::SETTING]
        ));
    }

    public function testExistingShopsGoOnWithTheirPeriod(): void
    {
        $general = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'nuevo5BackendLogDays'");
        foreach ([null, 'i:0;', 's:2:"90";'] as $value) {
            $this->removeSetting();
            $this->connection->delete('s_core_config_values', ['element_id' => $general]);
            if ($value !== null) {
                $this->connection->insert('s_core_config_values', ['element_id' => $general, 'shop_id' => 1, 'value' => $value]);
            }
            $this->runMigration('update');
            static::assertSame(['i:365;', $value ?? 'i:30;', 'Log'], $this->setting());
        }

        // A second run changes nothing, whatever the operator set in the meantime
        $this->connection->executeStatement('DELETE v FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = ?', [Migrations_Migration3227::SETTING]);
        $this->runMigration('update');
        static::assertSame(['i:365;', null, 'Log'], $this->setting());
    }

    /**
     * @param 'install'|'update' $mode
     */
    private function runMigration(string $mode): void
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3227::class, $migration);
        $migration->up($mode);
        foreach ($migration->getSql() as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    private function removeSetting(): void
    {
        $id = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [Migrations_Migration3227::SETTING]);
        $this->connection->delete('s_core_config_values', ['element_id' => $id]);
        $this->connection->delete('s_core_config_element_translations', ['element_id' => $id]);
        $this->connection->delete('s_core_config_elements', ['id' => $id]);
    }

    /**
     * @return array{string, string|null, string} default, value, form
     */
    private function setting(): array
    {
        $rows = $this->connection->fetchAllNumeric(
            'SELECT e.value, v.value, f.name FROM s_core_config_elements e
             INNER JOIN s_core_config_forms f ON f.id = e.form_id
             LEFT JOIN s_core_config_values v ON v.element_id = e.id
             WHERE e.name = ?',
            [Migrations_Migration3227::SETTING]
        );
        static::assertCount(1, $rows);

        return [(string) $rows[0][0], $rows[0][1] !== null ? (string) $rows[0][1] : null, (string) $rows[0][2]];
    }
}
