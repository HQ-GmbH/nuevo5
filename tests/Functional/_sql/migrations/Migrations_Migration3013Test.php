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
use Migrations_Migration3013;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3013Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3013;

    private const TEST_SHOP_ID = 9913;

    public function testMigrationReplacesOnlyDeliveredValues(): void
    {
        $connection = $this->getConnection();
        // loads the migration file, which declares the class and its constants
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3013::class, $migration);

        [$namespace, $name, $locale, $delivered, $new] = Migrations_Migration3013::SNIPPETS[0];
        $localeId = (int) $connection->fetchOne('SELECT id FROM s_core_locales WHERE locale = ?', [$locale]);
        $otherLocaleId = (int) $connection->fetchOne('SELECT id FROM s_core_locales WHERE locale <> ? ORDER BY id LIMIT 1', [$locale]);
        static::assertGreaterThan(0, $localeId);
        static::assertGreaterThan(0, $otherLocaleId);

        $insert = 'INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty) VALUES (?, ?, ?, ?, ?, NOW(), NOW(), ?)';
        // delivered value, not changed by the operator
        $connection->executeStatement($insert, [$namespace, self::TEST_SHOP_ID, $localeId, $name, $delivered, 0]);
        // delivered value, but marked as changed by the operator
        $connection->executeStatement($insert, [$namespace, self::TEST_SHOP_ID + 1, $localeId, $name, $delivered, 1]);
        // own value
        $connection->executeStatement($insert, [$namespace, self::TEST_SHOP_ID + 2, $localeId, $name, 'Own text', 0]);
        // delivered value of this locale, but stored for another locale
        $connection->executeStatement($insert, [$namespace, self::TEST_SHOP_ID, $otherLocaleId, $name, $delivered, 0]);

        // forum entry with the value of Migration 3011, online help with an own value of the operator
        $menu = 'UPDATE s_core_menu SET onclick = ? WHERE `name` = ?';
        $connection->executeStatement($menu, [Migrations_Migration3013::MENU_ONCLICK['Zum Forum'], 'Zum Forum']);
        $connection->executeStatement($menu, ["window.open('https://example.org/help')", 'Onlinehilfe aufrufen']);

        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $connection->executeStatement($sql);
        }

        $snippet = 'SELECT `value` FROM s_core_snippets WHERE shopID = ? AND localeID = ? AND `namespace` = ? AND `name` = ?';
        static::assertSame($new, $connection->fetchOne($snippet, [self::TEST_SHOP_ID, $localeId, $namespace, $name]));
        static::assertSame($delivered, $connection->fetchOne($snippet, [self::TEST_SHOP_ID + 1, $localeId, $namespace, $name]));
        static::assertSame('Own text', $connection->fetchOne($snippet, [self::TEST_SHOP_ID + 2, $localeId, $namespace, $name]));
        static::assertSame($delivered, $connection->fetchOne($snippet, [self::TEST_SHOP_ID, $otherLocaleId, $namespace, $name]));

        $onclick = 'SELECT onclick FROM s_core_menu WHERE `name` = ?';
        static::assertSame(
            sprintf("window.open('%s')", Migrations_Migration3013::DISCUSSIONS_URL),
            $connection->fetchOne($onclick, ['Zum Forum'])
        );
        static::assertSame("window.open('https://example.org/help')", $connection->fetchOne($onclick, ['Onlinehilfe aufrufen']));
    }

    /**
     * Forum and online help of the help menu lead to the GitHub Discussions of the project.
     */
    public function testInstalledShopLinksForumAndHelpToDiscussions(): void
    {
        $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        $onclick = 'SELECT onclick FROM s_core_menu WHERE `name` = ?';
        $expected = sprintf("window.open('%s')", Migrations_Migration3013::DISCUSSIONS_URL);

        static::assertSame($expected, $this->getConnection()->fetchOne($onclick, ['Zum Forum']));
        static::assertSame($expected, $this->getConnection()->fetchOne($onclick, ['Onlinehilfe aufrufen']));
    }

    /**
     * The migration writes the same values as a fresh installation gets from the snippet files, and the new values
     * do not name Shopware.
     */
    public function testNewValuesMatchTheSnippetFiles(): void
    {
        $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        $root = __DIR__ . '/../../../../';
        /** @var array<string, string> $files */
        $files = [
            'backend/swag_update/main' => $root . 'engine/Shopware/Plugins/Default/Backend/SwagUpdate/Snippets/backend/swag_update/main.ini',
        ];

        foreach (Migrations_Migration3013::SNIPPETS as [$namespace, $name, $locale, $delivered, $new]) {
            $file = $files[$namespace] ?? $root . 'snippets/' . $namespace . '.ini';
            $values = parse_ini_file($file, true);
            static::assertIsArray($values, $file);
            static::assertSame($new, $values[$locale][$name] ?? null, sprintf('%s [%s] %s', $namespace, $locale, $name));
            static::assertNotSame($delivered, $new, $name);
            $visible = preg_replace('#https?://[^\s\'"\\\\]+#', ' ', $new);
            static::assertIsString($visible);
            static::assertDoesNotMatchRegularExpression('/\bShopware\b/i', $visible, $name);
            static::assertStringNotContainsString('nuevo5.de/#mitwirken', $new, $name);
        }
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
