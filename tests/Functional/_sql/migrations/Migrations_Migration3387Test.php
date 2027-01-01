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

class Migrations_Migration3387Test extends TestCase
{
    use MigrationTestTrait;

    public function testKeepsStoredLinesWhenRepeated(): void
    {
        $connection = $this->createPDOConnection();
        $connection->exec('INSERT INTO `s_nuevo5_order_shipping_taxes` (`order_id`, `tax_rate`, `gross`, `net`, `tax`) VALUES (2147483000, 19, 4.90, 4.12, 0.78)');
        try {
            foreach ([AbstractMigration::MODUS_INSTALL, AbstractMigration::MODUS_UPDATE] as $modus) {
                $migration = $this->getMigration($connection, 3387);
                $migration->up($modus);
                foreach ($migration->getSql() as $sql) {
                    $connection->exec($sql);
                }
            }
            $result = $connection->query('SELECT `tax_rate`, `gross`, `net`, `tax`, `follows_products` FROM `s_nuevo5_order_shipping_taxes` WHERE `order_id` = 2147483000');
            static::assertNotFalse($result);
            static::assertEquals([['tax_rate' => 19, 'gross' => 4.9, 'net' => 4.12, 'tax' => 0.78, 'follows_products' => 0]], $result->fetchAll(PDO::FETCH_ASSOC));
        } finally {
            $connection->exec('DELETE FROM `s_nuevo5_order_shipping_taxes` WHERE `order_id` = 2147483000');
        }
    }
}
