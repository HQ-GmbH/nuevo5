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

use Migrations_Migration3230;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class Migrations_Migration3230Test extends TestCase
{
    use ContainerTrait;

    protected function setUp(): void
    {
        parent::setUp();

        require_once __DIR__ . '/../../../../_sql/migrations/3230-emotion-autofill.php';
    }

    public function testColumnIsEmptyByDefault(): void
    {
        $column = $this->getContainer()->get('dbal_connection')->fetchAssociative(
            "SELECT IS_NULLABLE, DATA_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_emotion' AND COLUMN_NAME = 'autofill'"
        );

        static::assertIsArray($column);
        static::assertSame('YES', $column['IS_NULLABLE']);
        static::assertSame('mediumtext', strtolower((string) $column['DATA_TYPE']));
    }

    public function testAddsTheColumnOnlyOnce(): void
    {
        static::assertCount(1, $this->getStatements('0'));
        static::assertSame([], $this->getStatements('1'));
    }

    /**
     * @return array<string>
     */
    private function getStatements(string $existingColumns): array
    {
        $statement = static::createStub(PDOStatement::class);
        $statement->method('fetchColumn')->willReturn($existingColumns);
        $connection = static::createStub(PDO::class);
        $connection->method('query')->willReturn($statement);
        $migration = new Migrations_Migration3230($connection);
        $migration->up('update');

        return $migration->getSql();
    }
}
