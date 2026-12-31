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
use Shopware_Components_StringCompiler;

class Migrations_Migration3347Test extends TestCase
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

    public function testOnlyNewShopsNameTheEndOfTheChosenVoucher(): void
    {
        $delivered = 'Ihr Gutschein ist 2 Monate gültig und kann mit dem Code "X" eingelöst werden.';
        $this->store($delivered);
        $this->migrate(AbstractMigration::MODUS_UPDATE);
        static::assertSame([$delivered, '<p>' . $delivered . '</p>'], $this->stored(), 'existing shops keep their text');

        $this->migrate(AbstractMigration::MODUS_INSTALL);
        $this->migrate(AbstractMigration::MODUS_INSTALL);
        [$text, $html] = $this->stored();
        static::assertSame('<p>' . $text . '</p>', $html);
        static::assertSame('Ihr Gutschein ist bis einschließlich 31.03.2027 gültig und kann mit dem Code "X" eingelöst werden.', $this->fill($text, '2027-03-31'));
        static::assertSame('Ihr Gutschein kann mit dem Code "X" eingelöst werden.', $this->fill($text, null));

        $this->store('Eigener Text, 3 Wochen');
        $this->migrate(AbstractMigration::MODUS_INSTALL);
        static::assertSame('Eigener Text, 3 Wochen', $this->stored()[0]);
    }

    public function testTheInstallationHasTheNewText(): void
    {
        foreach ($this->stored() as $text) {
            static::assertStringContainsString('{$sVouchervalidto|date_format:', $text);
            static::assertStringNotContainsString('2 Monate', $text);
        }
    }

    public function testEnglishShopsGetTheSame(): void
    {
        $sql = (string) file_get_contents(__DIR__ . '/../../../../recovery/install/data/sql/en.sql');
        static::assertStringNotContainsString('two months', $sql);
        static::assertSame(2, preg_match_all('/Your voucher \{if .*? by entering the code/', $sql, $matches));
        foreach ($matches[0] as $text) {
            static::assertSame('Your voucher is valid until 31/03/2027 and can be redeemed by entering the code', $this->fill($text, '2027-03-31'));
            static::assertSame('Your voucher can be redeemed by entering the code', $this->fill($text, null));
        }
    }

    private function fill(string $text, ?string $validTo): string
    {
        return (string) (new Shopware_Components_StringCompiler(clone Shopware()->Container()->get('template')))->compileString($text, ['sVouchervalidto' => $validTo]);
    }

    private function store(string $text): void
    {
        $this->connection->prepare("UPDATE `s_core_config_mails` SET `content` = ?, `contentHTML` = ? WHERE `name` = 'sCANCELEDVOUCHER'")->execute([$text, '<p>' . $text . '</p>']);
    }

    /**
     * @return array{string, string}
     */
    private function stored(): array
    {
        $result = $this->connection->query("SELECT `content`, `contentHTML` FROM `s_core_config_mails` WHERE `name` = 'sCANCELEDVOUCHER'");
        static::assertNotFalse($result);
        $row = $result->fetch(PDO::FETCH_NUM);
        static::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    /**
     * @param AbstractMigration::MODUS_* $modus
     */
    private function migrate(string $modus): void
    {
        $migration = $this->getMigration($this->connection, 3347);
        $migration->up($modus);
        foreach ($migration->getSql() as $sql) {
            $this->connection->exec($sql);
        }
    }
}
