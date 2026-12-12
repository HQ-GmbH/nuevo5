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
use Migrations_Migration3012;
use Migrations_Migration3013;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3012Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3012;

    private const TEST_SHOP_ID = 9912;

    public function testMigrationReplacesOnlyDeliveredValues(): void
    {
        $connection = $this->getConnection();
        // loads the migration file, which declares the class and its constants
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3012::class, $migration);

        [$namespace, $name, $locale, $delivered, $new] = Migrations_Migration3012::SNIPPETS[0];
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

        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $connection->executeStatement($sql);
        }

        $snippet = 'SELECT `value` FROM s_core_snippets WHERE shopID = ? AND localeID = ? AND `namespace` = ? AND `name` = ?';
        static::assertSame($new, $connection->fetchOne($snippet, [self::TEST_SHOP_ID, $localeId, $namespace, $name]));
        static::assertSame($delivered, $connection->fetchOne($snippet, [self::TEST_SHOP_ID + 1, $localeId, $namespace, $name]));
        static::assertSame('Own text', $connection->fetchOne($snippet, [self::TEST_SHOP_ID + 2, $localeId, $namespace, $name]));
        static::assertSame($delivered, $connection->fetchOne($snippet, [self::TEST_SHOP_ID, $otherLocaleId, $namespace, $name]));
    }

    /**
     * The migration writes the same values as a fresh installation gets from the snippet files, or values that
     * Migration 3013 (visible texts, links to the Discussions) changes into them afterwards, and the new values no
     * longer name the account, ID or store of shopware AG.
     */
    public function testNewValuesMatchTheSnippetFiles(): void
    {
        $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        $this->getMigration($this->createPDOConnection(), 3013);
        $changedLater = [];
        foreach (Migrations_Migration3013::SNIPPETS as [$namespace, $name, $locale, $delivered, $new]) {
            $changedLater[$namespace][$name][$locale][$delivered] = $new;
        }
        $root = __DIR__ . '/../../../../';
        $files = [
            'backend/swag_update/main' => $root . 'engine/Shopware/Plugins/Default/Backend/SwagUpdate/Snippets/backend/swag_update/main.ini',
        ];

        foreach (Migrations_Migration3012::SNIPPETS as [$namespace, $name, $locale, $delivered, $new]) {
            $file = $files[$namespace] ?? $root . 'snippets/' . $namespace . '.ini';
            $values = parse_ini_file($file, true);
            static::assertIsArray($values, $file);
            $expected = $changedLater[$namespace][$name][$locale][$new] ?? $new;
            static::assertSame($expected, $values[$locale][$name] ?? null, sprintf('%s [%s] %s', $namespace, $locale, $name));
            static::assertNotSame($delivered, $new, $name);
            static::assertDoesNotMatchRegularExpression('/\bShopware\b/i', $new, $name);
        }
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
