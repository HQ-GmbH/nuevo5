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
use Migrations_Migration3011;
use Migrations_Migration3012;
use Migrations_Migration3013;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3011Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3011;

    private const TEST_SHOP_ID = 9911;

    public function testMigrationReplacesOnlyDeliveredValues(): void
    {
        $connection = $this->getConnection();
        // loads the migration file, which declares the class and its constants
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3011::class, $migration);

        [$namespace, $name, $delivered, $new] = Migrations_Migration3011::SNIPPETS[0];
        $insert = 'INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty) VALUES (?, ?, ?, ?, ?, NOW(), NOW(), ?)';
        // delivered value, not changed by the operator / delivered value, but marked as changed / own value
        $connection->executeStatement($insert, [$namespace, self::TEST_SHOP_ID, 1, $name, $delivered, 0]);
        $connection->executeStatement($insert, [$namespace, self::TEST_SHOP_ID, 2, $name, $delivered, 1]);
        $connection->executeStatement($insert, [$namespace, self::TEST_SHOP_ID, 3, $name, 'Own text', 0]);

        $connection->executeStatement("UPDATE s_core_menu SET onclick = ? WHERE `name` = 'Zum Forum'", [Migrations_Migration3011::FORUM_MENU_ONCLICK]);

        $pluginIds = array_map('intval', $connection->fetchFirstColumn('SELECT id FROM s_core_plugins ORDER BY id LIMIT 2'));
        static::assertCount(2, $pluginIds);
        $connection->executeStatement(
            "UPDATE s_core_plugins SET author = 'shopware AG', support = ?, link = ? WHERE id = ?",
            [Migrations_Migration3011::PLUGIN_SUPPORT_URLS[0], Migrations_Migration3011::PLUGIN_LINK, $pluginIds[0]]
        );
        $connection->executeStatement(
            "UPDATE s_core_plugins SET author = 'Other vendor', support = ?, link = ? WHERE id = ?",
            [Migrations_Migration3011::PLUGIN_SUPPORT_URLS[0], Migrations_Migration3011::PLUGIN_LINK, $pluginIds[1]]
        );

        $connection->executeStatement(
            "UPDATE s_core_config_elements SET `value` = ? WHERE `name` = 'seobacklinkwhitelist'",
            [serialize(Migrations_Migration3011::BACKLINK_WHITELIST)]
        );

        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $connection->executeStatement($sql);
        }

        $snippet = 'SELECT `value` FROM s_core_snippets WHERE shopID = ? AND localeID = ? AND `namespace` = ? AND `name` = ?';
        static::assertSame($new, $connection->fetchOne($snippet, [self::TEST_SHOP_ID, 1, $namespace, $name]));
        static::assertSame($delivered, $connection->fetchOne($snippet, [self::TEST_SHOP_ID, 2, $namespace, $name]));
        static::assertSame('Own text', $connection->fetchOne($snippet, [self::TEST_SHOP_ID, 3, $namespace, $name]));

        static::assertSame(
            "window.open('https://www.nuevo5.de/#mitwirken')",
            $connection->fetchOne("SELECT onclick FROM s_core_menu WHERE `name` = 'Zum Forum'")
        );

        $plugin = 'SELECT support, link FROM s_core_plugins WHERE id = ?';
        static::assertSame(
            ['support' => Migrations_Migration3011::PROJECT_URL, 'link' => Migrations_Migration3011::PROJECT_URL],
            $connection->fetchAssociative($plugin, [$pluginIds[0]])
        );
        static::assertSame(
            ['support' => Migrations_Migration3011::PLUGIN_SUPPORT_URLS[0], 'link' => Migrations_Migration3011::PLUGIN_LINK],
            $connection->fetchAssociative($plugin, [$pluginIds[1]])
        );

        static::assertSame(
            serialize('www.nuevo5.de'),
            $connection->fetchOne("SELECT `value` FROM s_core_config_elements WHERE `name` = 'seobacklinkwhitelist'")
        );
    }

    /**
     * The migration writes the same values as a fresh installation gets from the snippet files, or values that
     * Migrations 3012 (store texts) and 3013 (visible texts, links to the Discussions) change into them afterwards.
     */
    public function testNewValuesMatchTheSnippetFiles(): void
    {
        $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        $this->getMigration($this->createPDOConnection(), 3012);
        $this->getMigration($this->createPDOConnection(), 3013);
        $changedLater = [];
        foreach ([Migrations_Migration3012::SNIPPETS, Migrations_Migration3013::SNIPPETS] as $snippets) {
            foreach ($snippets as [$namespace, $name, $locale, $delivered, $new]) {
                $changedLater[$namespace][$name][$delivered] = $new;
            }
        }
        $root = __DIR__ . '/../../../../';
        $files = [
            'backend/swag_update/main' => $root . 'engine/Shopware/Plugins/Default/Backend/SwagUpdate/Snippets/backend/swag_update/main.ini',
        ];

        foreach (Migrations_Migration3011::SNIPPETS as [$namespace, $name, $delivered, $new]) {
            $file = $files[$namespace] ?? $root . 'snippets/' . $namespace . '.ini';
            $values = parse_ini_file($file, true);
            static::assertIsArray($values, $file);
            while (isset($changedLater[$namespace][$name][$new])) {
                $new = $changedLater[$namespace][$name][$new];
            }
            $found = false;
            foreach ($values as $locale) {
                if (($locale[$name] ?? null) === $new) {
                    $found = true;
                }
            }
            static::assertTrue($found, $namespace . ' ' . $name);
            static::assertStringNotContainsString('shopware.com', $new);
        }
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
