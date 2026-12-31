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

class Migrations_Migration3346Test extends TestCase
{
    use MigrationTestTrait;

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

    public function testNewShopsUseTheInvisibleFieldForAllForms(): void
    {
        $delivered = ['captchaMethod' => 'default', 'registerCaptcha' => 'nocaptcha', 'newsletterCaptcha' => 'nocaptcha', 'passwordResetCaptcha' => 'nocaptcha', 'notificationCaptchaConfig' => 'nocaptcha'];
        $this->store($delivered);
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        static::assertEquals($delivered, $this->stored(), 'existing shops stay as they are');

        $honeypot = array_fill_keys(array_keys($delivered), 'honeypot');
        $this->migrate(AbstractMigration::MODUS_INSTALL);
        static::assertEquals($honeypot, $this->stored());
        $this->migrate(AbstractMigration::MODUS_INSTALL);
        static::assertEquals($honeypot, $this->stored());

        $this->store(['captchaMethod' => 'legacy']);
        $this->migrate(AbstractMigration::MODUS_INSTALL);
        static::assertSame('legacy', $this->stored()['captchaMethod'], 'another value was chosen');
    }

    /**
     * @param array<string, string> $values
     */
    private function store(array $values): void
    {
        $statement = $this->connection->prepare('UPDATE `s_core_config_elements` SET `value` = ? WHERE `name` = ?');
        foreach ($values as $name => $value) {
            $statement->execute([serialize($value), $name]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $result = $this->connection->query("SELECT `name`, `value` FROM `s_core_config_elements` WHERE `name` IN ('captchaMethod', 'registerCaptcha', 'newsletterCaptcha', 'passwordResetCaptcha', 'notificationCaptchaConfig')");
        static::assertNotFalse($result);

        return array_map(static fn (?string $value): mixed => unserialize((string) $value, ['allowed_classes' => false]), $result->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(string $modus): void
    {
        $migration = $this->getMigration($this->connection, 3346);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            $this->connection->exec($sql);
        }
    }
}
