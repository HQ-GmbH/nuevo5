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
use Migrations_Migration3015;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3015Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3015;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3015-premium-not-added-snippet.php';
    }

    public function testSnippetExistsInGermanAndEnglish(): void
    {
        foreach (Migrations_Migration3015::VALUES as $locale => $value) {
            static::assertSame($value, $this->getSnippet($locale), $locale);
        }
    }

    public function testSnippetMatchesTheIniFile(): void
    {
        $ini = parse_ini_file(__DIR__ . '/../../../../snippets/frontend.ini', true, INI_SCANNER_RAW);
        static::assertIsArray($ini);
        foreach (Migrations_Migration3015::VALUES as $locale => $value) {
            static::assertSame($value, $ini[$locale][Migrations_Migration3015::SNIPPET_NAME], $locale);
        }
    }

    public function testMigrationAddsMissingSnippetsAndKeepsExistingOnes(): void
    {
        $this->getConnection()->executeStatement(
            'DELETE FROM s_core_snippets WHERE `namespace` = ? AND `name` = ?',
            [Migrations_Migration3015::SNIPPET_NAMESPACE, Migrations_Migration3015::SNIPPET_NAME]
        );
        $this->getConnection()->executeStatement(
            "INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)
             SELECT ?, 1, id, ?, 'Own text', NOW(), NOW(), 1 FROM s_core_locales WHERE locale = 'en_GB'",
            [Migrations_Migration3015::SNIPPET_NAMESPACE, Migrations_Migration3015::SNIPPET_NAME]
        );

        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3015::class, $migration);
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $this->getConnection()->executeStatement($sql);
        }

        static::assertSame('Own text', $this->getSnippet('en_GB'));
        static::assertSame(Migrations_Migration3015::VALUES['de_DE'], $this->getSnippet('de_DE'));
    }

    private function getSnippet(string $locale): ?string
    {
        $value = $this->getConnection()->fetchOne(
            'SELECT s.`value` FROM s_core_snippets s JOIN s_core_locales l ON l.id = s.localeID
             WHERE s.`namespace` = ? AND s.`name` = ? AND s.shopID = 1 AND l.locale = ?',
            [Migrations_Migration3015::SNIPPET_NAMESPACE, Migrations_Migration3015::SNIPPET_NAME, $locale]
        );

        return $value === false ? null : (string) $value;
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
