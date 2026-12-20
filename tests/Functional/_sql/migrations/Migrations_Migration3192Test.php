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
use Migrations_Migration3192;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Datev\OssTaxRules;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

/**
 * Migration 3192 runs here itself: the demo data of the test installation are loaded after the migrations and
 * replace the tax rules.
 */
class Migrations_Migration3192Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3192-datev-oss-tax-rules.php';
    }

    public function testCreatesInactiveSuggestionsAndKeepsOwnRules(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $standardGroup = (int) $connection->fetchOne('SELECT id FROM s_core_tax WHERE tax = 19.00 ORDER BY id LIMIT 1');
        $austria = (int) $connection->fetchOne("SELECT MIN(id) FROM s_core_countries WHERE countryiso = 'AT'");
        $customerGroups = array_map('intval', $connection->fetchFirstColumn('SELECT id FROM s_core_customergroups ORDER BY id'));
        static::assertGreaterThan(0, $standardGroup);
        static::assertNotSame([], $customerGroups);

        // Start: no suggestions, an own rule for Austria and the first customer group
        $connection->executeStatement('DELETE FROM ' . OssTaxRules::TABLE);
        $connection->executeStatement("DELETE FROM s_core_tax_rules WHERE name LIKE 'OSS-Vorbelegung %' OR countryID = ?", [$austria]);
        $connection->insert('s_core_tax_rules', ['areaID' => null, 'countryID' => $austria, 'stateID' => null, 'groupID' => $standardGroup, 'customer_groupID' => $customerGroups[0], 'tax' => '19.00', 'name' => 'Eigene Regel', 'active' => 1]);
        $own = (int) $connection->lastInsertId();

        $migration = $this->getMigration($this->createPDOConnection(), 3192);
        static::assertInstanceOf(Migrations_Migration3192::class, $migration);
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            // The table exists since the installation; CREATE TABLE would end the transaction of the test
            if (!str_starts_with(trim($sql), 'CREATE TABLE')) {
                $connection->executeStatement($sql);
            }
        }

        $rows = $connection->fetchAllAssociative(
            'SELECT r.id, r.tax, r.active, r.customer_groupID, o.rule_id IS NOT NULL AS tracked
             FROM s_core_tax_rules r LEFT JOIN ' . OssTaxRules::TABLE . ' o ON o.rule_id = r.id AND o.group_id = r.groupID AND o.country_id = r.countryID AND o.customer_group_id = r.customer_groupID
             WHERE r.countryID = ? AND r.groupID = ? ORDER BY r.customer_groupID',
            [$austria, $standardGroup]
        );
        static::assertCount(\count($customerGroups), $rows, 'one rule per customer group');
        foreach ($rows as $row) {
            if ((int) $row['id'] === $own) {
                static::assertSame(['19.00', 1, 0], [(string) $row['tax'], (int) $row['active'], (int) $row['tracked']], 'own rule unchanged and not a suggestion');
                continue;
            }
            static::assertSame(['20.00', 0, 1], [(string) $row['tax'], (int) $row['active'], (int) $row['tracked']], 'suggestion, inactive');
        }
        static::assertSame(0, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM s_core_tax_rules r JOIN s_core_countries c ON c.id = r.countryID JOIN ' . OssTaxRules::TABLE . " o ON o.rule_id = r.id WHERE c.countryiso = 'DE'"
        ), 'no rule for the seller country');
        static::assertFalse((new OssTaxRules($connection, new DatevSettingsStore($connection)))->applied(), 'the tax calculation does not change');
    }
}
