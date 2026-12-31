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

class Migrations_Migration3365Test extends TestCase
{
    use MigrationTestTrait;

    private const DELIVERED = 'sPage,sPerPage,sSupplier,sFilterProperties,p,n,s,f';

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

    public function testOnlyNewShopsGetTheNewDefault(): void
    {
        static::assertSame(self::DELIVERED, $this->migrated(self::DELIVERED, AbstractMigration::MODUS_UPDATE));
        $parameters = explode(',', $this->migrated(self::DELIVERED, AbstractMigration::MODUS_INSTALL));
        static::assertSame(['sPage', 'p'], array_values(array_diff(explode(',', self::DELIVERED), $parameters)));
        static::assertSame([], array_diff(['sFilterDate', 'sFilterAuthor', 'sFilterTags', 'priceMin', 'min', 'sSort', 'o'], $parameters));
        static::assertSame($parameters, array_unique($parameters));
        static::assertSame('sPage,own', $this->migrated('sPage,own', AbstractMigration::MODUS_INSTALL));
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrated(string $value, string $modus): string
    {
        $this->connection->prepare("UPDATE `s_core_config_elements` SET `value` = ? WHERE `name` = 'seoqueryblacklist'")->execute([serialize($value)]);
        $migration = $this->getMigration($this->connection, 3365);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            $this->connection->exec($sql);
        }
        $result = $this->connection->query("SELECT `value` FROM `s_core_config_elements` WHERE `name` = 'seoqueryblacklist'");
        static::assertNotFalse($result);

        return (string) unserialize((string) $result->fetchColumn(), ['allowed_classes' => false]);
    }
}
