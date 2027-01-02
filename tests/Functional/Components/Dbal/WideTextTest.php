<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Enlight_Components_Db_Adapter_Pdo_Mysql;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Zend_Db_Statement_Exception;

/**
 * Comparisons with emojis, for columns that can store them and for those that cannot.
 */
class WideTextTest extends TestCase
{
    use ContainerTrait;

    /**
     * Only exists in the tests, so its name is no constant: the static analysis looks up constant statements
     */
    private string $table = 'n5_wide_text';

    private Connection $connection;

    private Enlight_Components_Db_Adapter_Pdo_Mysql $db;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->db = $this->getContainer()->get('db');
        $this->connection->executeStatement('CREATE TEMPORARY TABLE n5_wide_text (
            id INT PRIMARY KEY,
            narrow VARCHAR(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci,
            wide VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
            KEY narrow (narrow)
        ) ENGINE=InnoDB');
        foreach ([1 => ['Tasse ? rot', 'Tasse 😀 rot'], 2 => ['Ärmel', 'Ärmel'], 3 => ['�', 'Becher 🎉 rot'], 4 => ['?', '?']] as $id => [$narrow, $wide]) {
            $this->connection->executeStatement('INSERT INTO n5_wide_text VALUES (?, ?, ?)', [$id, $narrow, $wide]);
        }
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DROP TEMPORARY TABLE n5_wide_text');
    }

    /**
     * @param array<mixed> $params
     * @param list<int>    $expected
     */
    #[DataProvider('searches')]
    public function testSearch(string $condition, array $params, array $expected): void
    {
        $sql = "/* search */\n (SELECT id FROM n5_wide_text WHERE " . $condition . ') ORDER BY id';
        static::assertSame($expected, array_map(intval(...), $this->connection->fetchFirstColumn($sql, $params)));
        static::assertSame($expected, array_map(intval(...), $this->db->fetchCol($sql, $params)));
    }

    /**
     * @return iterable<string, array{string, array<mixed>, list<int>}>
     */
    public static function searches(): iterable
    {
        yield 'column without emojis' => ['narrow LIKE ?', ['%😀%'], []];
        yield 'equal' => ['narrow = :text', ['text' => 'Tasse 😀 rot'], []];
        yield 'both columns, upper and lower case as usual' => ['(narrow LIKE :text OR wide LIKE :text)', ['text' => 'tasse 😀%'], [1]];
        yield 'further values' => ['(narrow LIKE ? OR wide LIKE ?) AND id < ?', ['%🎉%', '%🎉%', 9], [3]];
        yield 'text in the statement' => ["(narrow = 'it''s 😀' OR wide LIKE '%😀%') AND wide <> ?", ['?'], [1]];
        yield 'placeholders in texts and comments' => ["narrow <> '? :a' /* ? :a */ AND (narrow = :a OR wide = :b)", ['a' => '😀', 'b' => 'ärmel'], [2]];
        yield 'functions' => ["CONCAT(narrow, :a) = '??' OR LOCATE(:b, wide) > 0", ['a' => '😀', 'b' => 'SE 😀'], [1]];
        yield 'umlauts and accents' => ['narrow LIKE ?', ['%ARMEL%'], [2]];
    }

    public function testListOfValues(): void
    {
        $sql = 'SELECT id FROM ' . $this->table . ' WHERE narrow IN (?) OR wide IN (?)';
        static::assertSame(['2'], $this->connection->fetchFirstColumn($sql, [['😀', 'ärmel'], ['🎉']], [ArrayParameterType::STRING, ArrayParameterType::STRING]));
    }

    public function testPreparedStatementsCanBeUsedAgain(): void
    {
        $sql = 'SELECT id FROM n5_wide_text WHERE narrow = ?';
        $dbal = $this->connection->prepare($sql);
        $zend = $this->db->prepare($sql);
        foreach (['ärmel' => ['2'], '😀' => [], '?' => ['4']] as $text => $expected) {
            $dbal->bindValue(1, $text);
            static::assertSame($expected, $dbal->executeQuery()->fetchFirstColumn(), $text);
            $zend->execute([$text]);
            static::assertSame($expected, $zend->fetchAll(PDO::FETCH_COLUMN), $text);
        }
    }

    public function testUsualTextsUseTheIndex(): void
    {
        foreach (['ärmel', 'Ärmel €'] as $text) {
            $plan = $this->connection->fetchAssociative('EXPLAIN SELECT id FROM n5_wide_text WHERE narrow = ?', [$text]);
            static::assertIsArray($plan);
            static::assertSame('narrow', $plan['key']);
        }
    }

    /**
     * The repeated comparison could find more rows than intended, and a column without emojis cannot store the text.
     *
     * @param list<string> $params
     */
    #[DataProvider('writes')]
    public function testStatementsThatWriteStayRefused(string $sql, array $params): void
    {
        $rows = 'SELECT * FROM ' . $this->table . ' ORDER BY id';
        $before = $this->connection->fetchAllAssociative($rows);
        try {
            $this->connection->executeStatement($sql, $params);
            static::fail('The database accepted the statement.');
        } catch (DriverException) {
        }
        try {
            $this->db->query($sql, $params);
            static::fail('The database accepted the statement.');
        } catch (Zend_Db_Statement_Exception) {
        }
        static::assertSame($before, $this->connection->fetchAllAssociative($rows));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function writes(): iterable
    {
        yield 'stored text' => ['UPDATE n5_wide_text SET narrow = CONCAT(narrow, ?) WHERE id = 2', [' 😀']];
        yield 'comparison in SET' => ['UPDATE n5_wide_text SET wide = IF(narrow = ?, 1, 2)', ['😀']];
        yield 'condition of UPDATE' => ['UPDATE n5_wide_text SET wide = ? WHERE narrow = ? OR wide = ?', ['x', '😀', 'tasse 😀 rot']];
        yield 'condition of DELETE' => ['/* SELECT */ DELETE FROM n5_wide_text WHERE narrow = ? OR wide = ?', ['😀', 'tasse 😀 rot']];
        yield 'INSERT with SELECT' => ['INSERT INTO n5_wide_text SELECT id + 10, narrow, wide FROM n5_wide_text WHERE narrow = ? OR wide = ?', ['😀', 'tasse 😀 rot']];
    }

    public function testOtherErrorsStay(): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('missing');
        $this->connection->fetchOne('SELECT missing FROM ' . $this->table . ' WHERE wide = ?', ['😀']);
    }
}
