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
use Migrations_Migration3240;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3240Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3240;
    private const WHERE = " WHERE `namespace` = 'frontend/index/footer' AND `name` = 'IndexCopyright' AND shopID = 1 AND localeID = 1";

    public function testDeliveredTextGetsTheLinkAndEditedTextStays(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $this->createMigration();
        $text = 'Realisiert mit nuevo5';
        foreach ([0 => Migrations_Migration3240::TEXTS[$text], 1 => $text] as $dirty => $expected) {
            $connection->executeStatement('DELETE FROM s_core_snippets' . self::WHERE);
            $connection->insert('s_core_snippets', [
                'namespace' => 'frontend/index/footer', 'shopID' => 1, 'localeID' => 1, 'name' => 'IndexCopyright', '`value`' => $text, 'dirty' => $dirty,
            ]);
            $this->runMigration();
            static::assertSame($expected, $connection->fetchOne('SELECT `value` FROM s_core_snippets' . self::WHERE));
        }
    }

    public function testMigrationAndDeliveredTextsAreEqual(): void
    {
        $this->createMigration();
        $texts = parse_ini_file(__DIR__ . '/../../../../snippets/frontend/index/footer.ini', true, INI_SCANNER_RAW);
        static::assertIsArray($texts);
        static::assertSame(
            array_values(Migrations_Migration3240::TEXTS),
            [stripslashes($texts['en_GB']['IndexCopyright']), stripslashes($texts['de_DE']['IndexCopyright'])]
        );
    }

    private function runMigration(): void
    {
        $migration = $this->createMigration();
        $migration->up('update');

        foreach ($migration->getSql() as $sql) {
            $this->getContainer()->get(Connection::class)->executeStatement($sql);
        }
    }

    private function createMigration(): Migrations_Migration3240
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3240::class, $migration);

        return $migration;
    }
}
