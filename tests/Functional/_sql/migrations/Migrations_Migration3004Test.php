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
use Migrations_Migration3004;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3004Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3004;

    public function testMailTemplatesLoadNoImagesFromShopwareDemo(): void
    {
        $count = (int) $this->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM s_core_config_mails WHERE context LIKE '%shopwaredemo.de%'"
        );

        static::assertSame(0, $count);
    }

    public function testLocalPlaceholderImageExists(): void
    {
        $this->loadMigration();

        static::assertFileExists(__DIR__ . '/../../../..' . Migrations_Migration3004::LOCAL_IMAGE_PATH);
    }

    public function testOnlyDeliveredValuesAreReplaced(): void
    {
        $this->loadMigration();

        $delivered = serialize([
            'sUser' => ['billing_company' => 'shopware AG', 'shipping_company' => 'Other AG', 'firstname' => 'shopware AG'],
            'image' => [
                'source' => 'https://www.shopwaredemo.de/media/image/e3/46/f9/SW10153_200x200.jpg',
                'sourceSet' => 'https://www.shopwaredemo.de/media/image/e3/46/f9/SW10153_200x200.jpg, https://www.shopwaredemo.de/media/image/e3/46/f9/SW10153_200x200.jpg 2x',
                'other' => 'https://shop.example/media/image/a.jpg',
            ],
        ]);

        $result = Migrations_Migration3004::neutralizeContext($delivered);
        static::assertIsString($result);

        $local = '/themes/Frontend/Responsive/frontend/_public/src/img/no-picture.jpg';
        static::assertSame([
            'sUser' => ['billing_company' => 'Muster GmbH', 'shipping_company' => 'Other AG', 'firstname' => 'shopware AG'],
            'image' => [
                'source' => $local,
                'sourceSet' => $local . ', ' . $local . ' 2x',
                'other' => 'https://shop.example/media/image/a.jpg',
            ],
        ], unserialize($result, ['allowed_classes' => false]));
    }

    public function testContextWithoutDeliveredValuesStaysUntouched(): void
    {
        $this->loadMigration();

        static::assertNull(Migrations_Migration3004::neutralizeContext(serialize(['sUser' => ['billing_company' => 'Muster GmbH']])));
        static::assertNull(Migrations_Migration3004::neutralizeContext('not serialized'));
    }

    public function testMigrationIsRepeatable(): void
    {
        $migration = $this->loadMigration();
        $migration->up('update');

        foreach ($migration->getSql() as $sql) {
            $this->getConnection()->executeStatement($sql);
        }

        $this->testMailTemplatesLoadNoImagesFromShopwareDemo();
    }

    private function loadMigration(): Migrations_Migration3004
    {
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3004::class, $migration);

        return $migration;
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
