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
use Migrations_Migration3016;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3016Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3016;

    protected function setUp(): void
    {
        parent::setUp();

        // Migration classes are not autoloaded; the migration manager skips classes that already exist
        require_once __DIR__ . '/../../../../_sql/migrations/3016-footer-snippet-typography.php';
    }

    public function testNewValuesMatchTheIniFile(): void
    {
        $ini = parse_ini_file(__DIR__ . '/../../../../snippets/frontend/index/menu_footer.ini', true);
        static::assertIsArray($ini);
        foreach (Migrations_Migration3016::SNIPPETS as [$locale, $name, , $new]) {
            static::assertSame($new, $ini[$locale][$name], $locale . ' ' . $name);
        }
    }

    public function testMigrationUpdatesDeliveredTextsAndKeepsOwnTexts(): void
    {
        foreach (Migrations_Migration3016::SNIPPETS as [$locale, $name, $delivered]) {
            $this->setSnippet($locale, $name, $delivered, 0);
        }
        $this->setSnippet('de_DE', 'sFooterShopNavi1', 'Shop Service', 1);

        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3016::class, $migration);
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $this->getConnection()->executeStatement($sql);
        }

        foreach (Migrations_Migration3016::SNIPPETS as [$locale, $name, $delivered, $new]) {
            $expected = $name === 'sFooterShopNavi1' ? $delivered : $new;
            static::assertSame($expected, $this->getSnippet($locale, $name), $locale . ' ' . $name);
        }
    }

    private function setSnippet(string $locale, string $name, string $value, int $dirty): void
    {
        $this->getConnection()->executeStatement(
            'DELETE s FROM s_core_snippets s JOIN s_core_locales l ON l.id = s.localeID
             WHERE s.`namespace` = ? AND s.`name` = ? AND s.shopID = 1 AND l.locale = ?',
            [Migrations_Migration3016::SNIPPET_NAMESPACE, $name, $locale]
        );
        $this->getConnection()->executeStatement(
            'INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)
             SELECT ?, 1, id, ?, ?, NOW(), NOW(), ? FROM s_core_locales WHERE locale = ?',
            [Migrations_Migration3016::SNIPPET_NAMESPACE, $name, $value, $dirty, $locale]
        );
    }

    private function getSnippet(string $locale, string $name): ?string
    {
        $value = $this->getConnection()->fetchOne(
            'SELECT s.`value` FROM s_core_snippets s JOIN s_core_locales l ON l.id = s.localeID
             WHERE s.`namespace` = ? AND s.`name` = ? AND s.shopID = 1 AND l.locale = ?',
            [Migrations_Migration3016::SNIPPET_NAMESPACE, $name, $locale]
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
