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

namespace Shopware\Tests\Functional\_sql\migrations;

use Nuevo5\Components\Newsletter\NewsletterDeliveries;
use Nuevo5\Components\Newsletter\NewsletterDeliveryRetention;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3361Test extends TestCase
{
    use MigrationTestTrait;

    private const ELEMENT = "(SELECT `id` FROM `s_core_config_elements` WHERE `name` = 'nuevo5NewsletterDeliveryDays')";

    private PDO $connection;

    protected function setUp(): void
    {
        $this->connection = $this->createPDOConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->connection->inTransaction()) {
            $this->connection->rollBack();
        }
    }

    public function testNewShopsHaveAPeriodAndExistingOnesDecide(): void
    {
        static::assertSame('nuevo5NewsletterDeliveryDays', (new ReflectionClassConstant(NewsletterDeliveryRetention::class, 'SETTING'))->getValue());
        static::assertSame('s_nuevo5_newsletter_delivery_sums', (new ReflectionClassConstant(NewsletterDeliveries::class, 'SUMS'))->getValue());
        foreach ([AbstractMigration::MODUS_INSTALL => [], AbstractMigration::MODUS_UPDATE => ['i:0;']] as $modus => $values) {
            $this->connection->exec('DELETE FROM `s_core_config_element_translations` WHERE `element_id` = ' . self::ELEMENT);
            $this->connection->exec('DELETE FROM `s_core_config_values` WHERE `element_id` = ' . self::ELEMENT);
            $this->connection->exec("DELETE FROM `s_core_config_elements` WHERE `name` = 'nuevo5NewsletterDeliveryDays'");
            $this->migrate($modus);
            $this->migrate($modus);

            static::assertSame(['i:' . NewsletterDeliveryRetention::DEFAULT_DAYS . ';'], $this->column("SELECT `value` FROM `s_core_config_elements` WHERE `name` = 'nuevo5NewsletterDeliveryDays'"));
            static::assertSame($values, $this->column('SELECT `value` FROM `s_core_config_values` WHERE `element_id` = ' . self::ELEMENT));
            static::assertCount(1, $this->column('SELECT `label` FROM `s_core_config_element_translations` WHERE `element_id` = ' . self::ELEMENT));
        }

        // The choice of the operator stays, also if the update is repeated
        $this->connection->exec("UPDATE `s_core_config_values` SET `value` = 'i:30;' WHERE `element_id` = " . self::ELEMENT);
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        static::assertSame(['i:30;'], $this->column('SELECT `value` FROM `s_core_config_values` WHERE `element_id` = ' . self::ELEMENT));
        $this->connection->exec('DELETE FROM `s_core_config_values` WHERE `element_id` = ' . self::ELEMENT);
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        static::assertSame([], $this->column('SELECT `value` FROM `s_core_config_values` WHERE `element_id` = ' . self::ELEMENT));
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(string $modus): void
    {
        $migration = $this->getMigration($this->connection, 3361);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            // The table exists; creating it would end the transaction of the test
            if (!str_starts_with($sql, 'CREATE TABLE')) {
                $this->connection->exec($sql);
            }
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
