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
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;
use Shopware_Components_StringCompiler;

class Migrations_Migration3380Test extends TestCase
{
    use ContainerTrait;
    use MigrationTestTrait;

    private const PLAIN = "{if \$additional.payment.name == \"prepayment\"}\n\nUnsere Bankverbindung:\nKonto: ###\nBLZ: ###\n{/if}";
    private const HTML = "{if \$additional.payment.name == \"prepayment\"}\n                Unsere Bankverbindung:<br/>\n                Konto: ###<br/>\n                BLZ: ###<br/>\n                {/if}";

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

    public function testTextsAreThoseOfTheInstallation(): void
    {
        $dump = str_replace(['\n', '\"'], ["\n", '"'], (string) file_get_contents(__DIR__ . '/../../../../_sql/install/latest.sql'));
        static::assertStringContainsString(self::PLAIN, $dump);
        static::assertStringContainsString(self::HTML, $dump);
        static::assertStringNotContainsString('###', (string) file_get_contents(__DIR__ . '/../../../../recovery/install/data/sql/en.sql'));
    }

    public function testNewShopsNameTheirBankAccount(): void
    {
        $this->store(0);
        $this->migrate(AbstractMigration::MODUS_INSTALL);
        [$plain, $html] = $this->texts();
        static::assertStringNotContainsString('###', $plain . $html);

        static::assertStringContainsString("\nUnsere Bankverbindung:\nBank <A>\nIBAN 1", $this->render($plain, "Bank <A>\nIBAN 1", 'prepayment'));
        static::assertStringContainsString("&lt;Bank&gt;<br />\nIBAN 1<br/>", $this->render($html, "<Bank>\nIBAN 1", 'prepayment'));
        foreach ([$plain, $html] as $text) {
            static::assertSame('AZ', $this->render($text, '', 'prepayment'), 'no account yet');
            static::assertSame('AZ', $this->render($text, 'Bank', 'invoice'));
        }
    }

    public function testExistingShopsKeepTheirText(): void
    {
        $this->store(0);
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        static::assertSame(['A' . self::PLAIN . 'Z', 'A' . self::HTML . 'Z'], $this->texts());

        $this->store(1);
        $this->migrate(AbstractMigration::MODUS_INSTALL);
        static::assertSame(['A' . self::PLAIN . 'Z', 'A' . self::HTML . 'Z'], $this->texts());
    }

    private function store(int $dirty): void
    {
        $this->connection->prepare("UPDATE s_core_config_mails SET content = ?, contentHTML = ?, dirty = ? WHERE name = 'sORDER'")
            ->execute(['A' . self::PLAIN . 'Z', 'A' . self::HTML . 'Z', $dirty]);
    }

    /**
     * @return array{string, string}
     */
    private function texts(): array
    {
        $result = $this->connection->query("SELECT content, contentHTML FROM s_core_config_mails WHERE name = 'sORDER'");
        static::assertNotFalse($result);
        $row = $result->fetch(PDO::FETCH_NUM);
        static::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    private function render(string $text, string $account, string $payment): string
    {
        return (new Shopware_Components_StringCompiler($this->getContainer()->get('template')))->compileString($text, [
            'additional' => ['payment' => ['name' => $payment]],
            'sConfig' => ['bankAccount' => $account],
        ]);
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(string $modus): void
    {
        $migration = $this->getMigration($this->connection, 3380);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            $this->connection->exec($sql);
        }
    }
}
