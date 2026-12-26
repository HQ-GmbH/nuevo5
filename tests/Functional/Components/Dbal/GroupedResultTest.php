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

namespace Shopware\Tests\Functional\Components\Dbal;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Dbal\GroupedResult;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * GroupedResult returns what PDO returns for the fetch modes it replaces.
 */
class GroupedResultTest extends TestCase
{
    #[DataProvider('queryProvider')]
    public function testSameAsPdo(string $sql): void
    {
        $connection = Shopware()->Container()->get(Connection::class);
        $pdo = $connection->getNativeConnection();
        static::assertInstanceOf(PDO::class, $pdo);

        $grouped = $pdo->query($sql);
        static::assertNotFalse($grouped);
        static::assertSame($grouped->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC), GroupedResult::fetchAllAssociativeGrouped($connection->executeQuery($sql)));

        $columns = $pdo->query($sql);
        static::assertNotFalse($columns);
        static::assertSame($columns->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN), GroupedResult::fetchAllColumnGrouped($connection->executeQuery($sql)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function queryProvider(): iterable
    {
        yield 'several rows' => ["SELECT 'a' AS g, 1 AS x, 'p' AS y UNION ALL SELECT 'b', 2, 'q' UNION ALL SELECT 'a', 3, NULL"];
        yield 'first column twice' => ['SELECT t.id, t.* FROM (SELECT 5 AS id, 1 AS x UNION ALL SELECT 6, 2) t'];
        yield 'another column twice' => ['SELECT 1 AS g, 2 AS x, 3 AS x'];
        yield 'numbers as text' => ["SELECT '7' AS g, 1 AS x"];
        yield 'NULL as key' => ['SELECT NULL AS g, 1 AS x UNION ALL SELECT NULL, 2'];
        yield 'NULL as key, first column twice' => ['SELECT t.id, t.* FROM (SELECT NULL AS id, 1 AS x) t'];
        yield 'no rows' => ['SELECT 1 AS g, 2 AS x FROM DUAL WHERE 1 = 0'];
    }
}
