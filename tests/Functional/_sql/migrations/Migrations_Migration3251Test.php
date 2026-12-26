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
use Migrations_Migration3251;
use Nuevo5\AdminApi\MailTemplate\UnencodedMailValues;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class Migrations_Migration3251Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        require_once __DIR__ . '/../../../../_sql/migrations/3251-mail-templates-encoding.php';
        $this->connection = $this->getContainer()->get('dbal_connection');
    }

    public function testDeliveredTemplatesEncodeValuesOfCustomers(): void
    {
        static::assertSame([], (new UnencodedMailValues($this->connection))->templates());
        static::assertStringContainsString('{$sUser.billing_lastname|escape}', $this->template('sORDERSTATEMAIL1')['html']);
    }

    public function testChangesDeliveredTemplatesAndTranslationsOnly(): void
    {
        $changed = $this->template('sORDERSTATEMAIL2');
        $changed['html'] = $this->delivered($changed['html']) . ' ';
        $this->store($changed);

        $delivered = $this->template('sORDERSTATEMAIL1');
        $expected = $delivered['html'];
        $delivered['html'] = $this->delivered($expected);
        static::assertNotSame($expected, $delivered['html']);
        static::assertContains(sha1($delivered['html']), Migrations_Migration3251::DELIVERED['sORDERSTATEMAIL1']);
        $this->store($delivered);

        foreach ([[$delivered, '98'], [$changed, '98']] as [$template, $language]) {
            $this->connection->insert('s_core_translations', [
                'objecttype' => 'config_mails',
                'objectkey' => $template['id'],
                'objectlanguage' => (string) $language,
                'objectdata' => serialize(['subject' => 'Ü', 'contentHtml' => $template['html']]),
            ]);
        }

        $found = (new UnencodedMailValues($this->connection))->templates();
        static::assertSame([$delivered['id'], $changed['id']], array_keys($found));

        foreach ([1, 2] as $_) {
            $this->migrate();
            static::assertSame($expected, $this->template('sORDERSTATEMAIL1')['html']);
            static::assertSame($changed['html'], $this->template('sORDERSTATEMAIL2')['html']);
            static::assertSame(['subject' => 'Ü', 'contentHtml' => $expected], $this->translation($delivered['id']));
            static::assertSame(['subject' => 'Ü', 'contentHtml' => $changed['html']], $this->translation($changed['id']));
        }
        static::assertSame([$changed['id']], array_keys((new UnencodedMailValues($this->connection))->templates()));
    }

    public function testTheEnglishTextsAreTheEncodedOnes(): void
    {
        $sql = (string) file_get_contents(__DIR__ . '/../../../../recovery/install/data/sql/en.sql');
        preg_match_all("/`?contentHTML`?\\s*=\\s*'((?:[^'\\\\]|\\\\.|'')*)'/s", $sql, $matches);
        static::assertCount(substr_count($sql, 'contentHTML'), $matches[1]);
        foreach ($matches[1] as $html) {
            static::assertSame([], UnencodedMailValues::in($html));
        }
    }

    private function delivered(string $html): string
    {
        return str_replace('|escape}', '}', $html);
    }

    /**
     * @return array{id: int, html: string}
     */
    private function template(string $name): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, contentHTML FROM s_core_config_mails WHERE name = ?', [$name]);
        static::assertIsArray($row);

        return ['id' => (int) $row['id'], 'html' => (string) $row['contentHTML']];
    }

    /**
     * @param array{id: int, html: string} $template
     */
    private function store(array $template): void
    {
        $this->connection->update('s_core_config_mails', ['contentHTML' => $template['html'], 'ishtml' => 1], ['id' => $template['id']]);
    }

    private function translation(int $id): mixed
    {
        return unserialize((string) $this->connection->fetchOne("SELECT objectdata FROM s_core_translations WHERE objecttype = 'config_mails' AND objectkey = ? AND objectlanguage = 98", [$id]));
    }

    private function migrate(): void
    {
        $pdo = $this->connection->getNativeConnection();
        static::assertInstanceOf(PDO::class, $pdo);
        $migration = new Migrations_Migration3251($pdo);
        $migration->up(AbstractMigration::MODUS_UPDATE);
        foreach ($migration->getSql() as $sql) {
            $pdo->exec($sql);
        }
    }
}
