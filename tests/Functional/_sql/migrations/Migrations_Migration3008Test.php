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
use Migrations_Migration3008;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3008Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3008;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // Migrations are not part of the autoloader
        require_once __DIR__ . '/../../../../_sql/migrations/3008-default-listing-labels.php';
    }

    public function testSnippetsExistInGermanAndEnglish(): void
    {
        foreach (Migrations_Migration3008::LABELS as [$name, $german, $english]) {
            static::assertSame($german, $this->getSnippet($name, 'de_DE'), $name);
            static::assertSame($english, $this->getSnippet($name, 'en_GB'), $name);
        }
    }

    public function testMigrationAddsMissingSnippetsAndKeepsExistingOnes(): void
    {
        $this->getConnection()->executeStatement(
            'DELETE FROM s_core_snippets WHERE `namespace` = ?',
            [Migrations_Migration3008::SNIPPET_NAMESPACE]
        );
        $this->getConnection()->executeStatement(
            "INSERT INTO s_core_snippets (`namespace`, shopID, localeID, `name`, `value`, created, updated, dirty)
             SELECT ?, 1, id, 'facet_price', 'Our price', NOW(), NOW(), 1 FROM s_core_locales WHERE locale = 'en_GB'",
            [Migrations_Migration3008::SNIPPET_NAMESPACE]
        );

        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3008::class, $migration);
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $this->getConnection()->executeStatement($sql);
        }

        static::assertSame('Our price', $this->getSnippet('facet_price', 'en_GB'));
        static::assertSame('Preis', $this->getSnippet('facet_price', 'de_DE'));
        static::assertSame('Manufacturer', $this->getSnippet('facet_manufacturer', 'en_GB'));
    }

    private function getSnippet(string $name, string $locale): ?string
    {
        $value = $this->getConnection()->fetchOne(
            'SELECT s.`value` FROM s_core_snippets s JOIN s_core_locales l ON l.id = s.localeID
             WHERE s.`namespace` = ? AND s.`name` = ? AND s.shopID = 1 AND l.locale = ?',
            [Migrations_Migration3008::SNIPPET_NAMESPACE, $name, $locale]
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
