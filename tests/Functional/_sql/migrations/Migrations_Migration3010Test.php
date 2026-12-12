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
use Migrations_Migration3010;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3010Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3010;

    public function testBillingTemplateLoadsNoImageFromShopwareDomains(): void
    {
        $count = (int) $this->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM s_billing_template WHERE `value` LIKE '%shopwaredemo.de%' OR `value` LIKE '%shopware.com%' OR `value` LIKE '%shopware.de%'"
        );

        static::assertSame(0, $count);
    }

    public function testMigrationEmptiesOnlyTheDeliveredValue(): void
    {
        $connection = $this->getConnection();
        // loads the migration file, which declares the class and its constant
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3010::class, $migration);

        // delivered state before the migration, plus an element changed by the shop operator
        $connection->executeStatement(
            "UPDATE s_billing_template SET `value` = ? WHERE `name` = 'top' AND `group` = 'header'",
            [Migrations_Migration3010::DELIVERED_LOGO]
        );
        $connection->executeStatement(
            "INSERT INTO s_billing_template (`name`, `value`, `typ`, `group`, `desc`, `position`, `show`)
             VALUES ('top', '<p>Own logo</p>', 1, 'header', 'Own element', 99, 1)"
        );
        $ownId = (int) $connection->lastInsertId();

        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $connection->executeStatement($sql);
        }

        static::assertSame(0, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM s_billing_template WHERE `value` = ?',
            [Migrations_Migration3010::DELIVERED_LOGO]
        ));
        static::assertSame('<p>Own logo</p>', $connection->fetchOne('SELECT `value` FROM s_billing_template WHERE `ID` = ?', [$ownId]));
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
