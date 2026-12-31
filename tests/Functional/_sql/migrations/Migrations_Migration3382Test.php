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

use Migrations_Migration3382;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;
use Shopware_Components_StringCompiler;

class Migrations_Migration3382Test extends TestCase
{
    use ContainerTrait;
    use MigrationTestTrait;

    private PDO $connection;

    protected function setUp(): void
    {
        $this->connection = $this->createPDOConnection();
        $this->connection->beginTransaction();
        $this->getMigration($this->connection, 3382);
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
    }

    public function testNewShopsNameTheirBankAccountOnce(): void
    {
        $this->store(Migrations_Migration3382::PLAIN_SHIPPED, Migrations_Migration3382::HTML_SHIPPED);
        $this->migrate(AbstractMigration::MODUS_INSTALL);
        [$plain, $html] = $this->texts();
        static::assertSame([Migrations_Migration3382::PLAIN, Migrations_Migration3382::HTML], [$plain, $html]);
        $this->assertFooter($plain, $html, 'Bankverbindung:');
    }

    public function testEnglishShops(): void
    {
        $count = preg_match_all("/UPDATE `s_core_config_elements` SET `value` = '[^']*' WHERE `name` = 'emailfooter\\w+'/", (string) file_get_contents(__DIR__ . '/../../../../recovery/install/data/sql/en.sql'), $statements);
        static::assertSame(2, $count);
        foreach ($statements[0] as $sql) {
            $this->connection->exec($sql);
        }
        $this->assertFooter(...[...$this->texts(), 'Bank account:']);
    }

    public function testExistingAndChangedFootersStay(): void
    {
        $this->store(Migrations_Migration3382::PLAIN_SHIPPED, Migrations_Migration3382::HTML_SHIPPED);
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        static::assertSame([Migrations_Migration3382::PLAIN_SHIPPED, Migrations_Migration3382::HTML_SHIPPED], $this->texts());

        $changed = [Migrations_Migration3382::PLAIN_SHIPPED . ' ', strtolower(Migrations_Migration3382::HTML_SHIPPED)];
        $this->store(...$changed);
        $this->migrate(AbstractMigration::MODUS_INSTALL);
        static::assertSame($changed, $this->texts());
    }

    private function assertFooter(string $plain, string $html, string $title): void
    {
        foreach ([$plain, $html] as $text) {
            foreach (['', 'prepayment', 'invoice'] as $payment) {
                static::assertStringNotContainsString($title, $this->render($text, '', $payment), 'no account yet');
                static::assertStringContainsString('Street 1', $this->render($text, '', $payment));
            }
            // The order confirmation names it above the footer
            static::assertStringNotContainsString('IBAN', $this->render($text, 'IBAN 1', 'prepayment'));
        }
        foreach (['', 'invoice'] as $payment) {
            static::assertStringEndsWith(" Shop\n\nCompany <A>\nStreet 1\n\n" . $title . "\nBank <A>\nIBAN 1\n", $this->render($plain, "Bank <A>\nIBAN 1", $payment));
            static::assertStringContainsString("Company &lt;A&gt;<br />\nStreet 1<br/>\n<br/>\n" . $title . "<br/>\nBank &lt;A&gt;<br />\nIBAN 1", $this->render($html, "Bank <A>\nIBAN 1", $payment));
        }
    }

    private function store(string $plain, string $html): void
    {
        $statement = $this->connection->prepare('UPDATE s_core_config_elements SET value = ? WHERE name = ?');
        $statement->execute([serialize($plain), 'emailfooterplain']);
        $statement->execute([serialize($html), 'emailfooterhtml']);
    }

    /**
     * @return array{string, string}
     */
    private function texts(): array
    {
        $statement = $this->connection->prepare('SELECT value FROM s_core_config_elements WHERE name = ?');
        $texts = [];
        foreach (['emailfooterplain', 'emailfooterhtml'] as $name) {
            $statement->execute([$name]);
            $text = unserialize((string) $statement->fetchColumn(), ['allowed_classes' => false]);
            static::assertIsString($text, $name);
            $texts[] = $text;
        }

        return [$texts[0], $texts[1]];
    }

    private function render(string $text, string $account, string $payment): string
    {
        return (new Shopware_Components_StringCompiler($this->getContainer()->get('template')))->compileString(
            $text,
            ['sConfig' => ['shopName' => 'Shop', 'bankAccount' => $account, 'address' => "Company <A>\nStreet 1"]] + ($payment === '' ? [] : ['additional' => ['payment' => ['name' => $payment]]])
        );
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(string $modus): void
    {
        $migration = $this->getMigration($this->connection, 3382);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            $this->connection->exec($sql);
        }
    }
}
