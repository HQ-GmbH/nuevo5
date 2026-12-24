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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Type;
use Doctrine\Deprecations\Deprecation;
use LogicException;
use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Components\Dbal\Connection as NuevoConnection;
use Nuevo5\Components\Dbal\QueryBuilder as NuevoQueryBuilder;
use Nuevo5\Doctrine\Dbal\Result;
use Nuevo5\Doctrine\Dbal\Statement;
use PDO;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Helper\CoreBridgeGuard;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use stdClass;

/**
 * Bridges of the core connection for code written against Doctrine DBAL 3 (see docs/handbuch/STICHPUNKTE.md,
 * "Doctrine ORM 3 / DBAL 4: Änderungen für Plugins").
 */
class Dbal4BridgeTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private NuevoConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(NuevoConnection::class, $connection);
        $this->connection = $connection;
        $this->connection->executeStatement('CREATE TEMPORARY TABLE nuevo5_dbal_bridge (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50) NOT NULL)');
        $this->connection->executeStatement("INSERT INTO nuevo5_dbal_bridge (name) VALUES ('a'), ('b'), ('c')");
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DROP TEMPORARY TABLE IF EXISTS nuevo5_dbal_bridge');
        parent::tearDown();
    }

    public function testConnectionKeepsRemovedMethods(): void
    {
        static::assertSame(1, $this->connection->executeUpdate('UPDATE nuevo5_dbal_bridge SET name = ? WHERE id = ?', ['x', 1]));
        static::assertSame(1, $this->connection->exec("UPDATE nuevo5_dbal_bridge SET name = 'y' WHERE id = 2"));
        static::assertSame(['x', 'y', 'c'], $this->connection->query('SELECT name FROM nuevo5_dbal_bridge ORDER BY id')->fetchFirstColumn());
        static::assertTrue($this->connection->getSchemaManager()->tablesExist(['s_articles']));
        static::assertSame('id = 1', (string) $this->connection->getExpressionBuilder()->eq('id', '1'));
        static::assertInstanceOf(PDO::class, $this->connection->getWrappedConnection()->getNativeConnection());
        static::assertSame("'5'", $this->connection->quote(5));
        static::assertSame("''", $this->connection->quote(null));
        static::assertSame("'a'", $this->connection->quote('a', PDO::PARAM_STR));

        $this->connection->insert('nuevo5_dbal_bridge', ['name' => 'd']);
        static::assertSame(4, (int) $this->connection->lastInsertId('ignored'));
    }

    /**
     * The rewrites of the plugin migration tool (dbal-result-fetch-removed) return the same rows as PDO did. DBAL 2 set
     * FETCH_ASSOC as default mode of the statement.
     */
    public function testReplacementsOfRemovedFetchModesReturnTheSameRows(): void
    {
        $native = $this->connection->getNativeConnection();
        static::assertInstanceOf(PDO::class, $native);
        $rows = static function (string $sql, int $mode) use ($native): array {
            $statement = $native->query($sql);
            static::assertNotFalse($statement);
            $statement->setFetchMode(PDO::FETCH_ASSOC);

            return $statement->fetchAll($mode);
        };

        // The key repeats: the last row wins
        foreach (['ORDER BY id', 'WHERE id > 99'] as $end) {
            $sql = "SELECT IF(name = 'c', 'a', name) AS k, id, name FROM nuevo5_dbal_bridge " . $end;
            foreach ([PDO::FETCH_UNIQUE, PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC, PDO::FETCH_GROUP | PDO::FETCH_UNIQUE, PDO::FETCH_GROUP | PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC] as $mode) {
                static::assertSame($rows($sql, $mode), $this->connection->executeQuery($sql)->fetchAllAssociativeIndexed());
            }
            $groups = [];
            foreach ($this->connection->executeQuery($sql)->fetchAllAssociative() as $row) {
                $groups[array_shift($row)][] = $row;
            }
            static::assertSame($rows($sql, PDO::FETCH_GROUP), $groups);

            $sql = 'SELECT name, id FROM nuevo5_dbal_bridge ' . $end;
            static::assertSame($rows($sql, PDO::FETCH_KEY_PAIR), $this->connection->executeQuery($sql)->fetchAllKeyValue());
        }
    }

    public function testResultKeepsFetchAndFetchAll(): void
    {
        $result = $this->connection->executeQuery('SELECT id, name FROM nuevo5_dbal_bridge ORDER BY id');
        static::assertInstanceOf(Result::class, $result);
        static::assertSame(['id' => '1', 'name' => 'a'], $result->fetch());
        static::assertSame(['2', 'b'], $result->fetch(PDO::FETCH_NUM));
        static::assertSame('3', $result->fetch(PDO::FETCH_COLUMN));

        static::assertSame(['a', 'b', 'c'], $this->connection->executeQuery('SELECT name FROM nuevo5_dbal_bridge ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        static::assertSame([['name' => 'a']], $this->connection->executeQuery('SELECT name FROM nuevo5_dbal_bridge WHERE id = 1')->fetchAll());
        static::assertSame([['a']], $this->connection->executeQuery('SELECT name FROM nuevo5_dbal_bridge WHERE id = 1')->fetchAll(\Doctrine\DBAL\FetchMode::NUMERIC));
    }

    public function testStatementKeepsExecuteWithParameters(): void
    {
        $statement = $this->connection->prepare('SELECT name FROM nuevo5_dbal_bridge WHERE id = ?');
        static::assertInstanceOf(Statement::class, $statement);
        static::assertSame('b', $statement->execute([2])->fetchOne());

        $statement = $this->connection->prepare('SELECT name FROM nuevo5_dbal_bridge WHERE id = :id');
        static::assertSame('c', $statement->executeQuery(['id' => 3])->fetchOne());

        $statement = $this->connection->prepare('UPDATE nuevo5_dbal_bridge SET name = :name WHERE id = :id');
        static::assertSame(1, (int) $statement->executeStatement(['name' => 'z', 'id' => 3]));

        $statement = $this->connection->prepare('SELECT name FROM nuevo5_dbal_bridge WHERE id = ?');
        $statement->bindValue(1, 3, PDO::PARAM_INT);
        static::assertSame('z', $statement->executeQuery()->fetchOne());
    }

    public function testStatementKeepsBindParamAndRowCount(): void
    {
        $statement = $this->connection->prepare('SELECT name FROM nuevo5_dbal_bridge WHERE id = :id');
        static::assertInstanceOf(Statement::class, $statement);
        $id = 1;
        static::assertTrue($statement->bindParam('id', $id, PDO::PARAM_INT));
        $id = 2;
        static::assertSame('b', $statement->execute()->fetchOne());
        $id = 3;
        static::assertSame('c', $statement->executeQuery()->fetchOne());

        $statement = $this->connection->prepare('UPDATE nuevo5_dbal_bridge SET name = ? WHERE id > 1');
        static::assertInstanceOf(Statement::class, $statement);
        $name = 'new';
        $statement->bindParam(1, $name);
        $statement->execute();
        static::assertSame(2, (int) $statement->rowCount());
        $name = 'newer';
        $statement->executeStatement();
        static::assertSame(2, (int) $statement->rowCount());
    }

    public function testLastBindingOfAParameterCounts(): void
    {
        $statement = $this->connection->prepare('SELECT name FROM nuevo5_dbal_bridge WHERE id = :id');
        static::assertInstanceOf(Statement::class, $statement);
        $id = 1;
        $statement->bindParam(':id', $id, PDO::PARAM_INT);
        static::assertSame('a', $statement->executeQuery()->fetchOne());
        $statement->bindValue('id', 2, PDO::PARAM_INT);
        static::assertSame('b', $statement->executeQuery()->fetchOne());
        $statement->bindParam('id', $id, PDO::PARAM_INT);
        $id = 3;
        static::assertSame('c', $statement->executeQuery()->fetchOne());
        $id = 1;
        static::assertSame('a', $statement->executeQuery()->fetchOne());
    }

    public function testQueryBuilderKeepsRemovedMethods(): void
    {
        $query = $this->connection->createQueryBuilder();
        static::assertInstanceOf(NuevoQueryBuilder::class, $query);

        $query->select(['id', 'name'])
            ->addSelect(['UPPER(name) AS upper_name'])
            ->from('nuevo5_dbal_bridge', 'bridge')
            ->where('bridge.id IN (:ids)')
            ->setParameter('ids', [1, 2], 101)
            ->orderBy('bridge.id');

        static::assertSame(['id', 'name', 'UPPER(name) AS upper_name'], $query->getSelectExpressions());
        static::assertSame(['id', 'name', 'UPPER(name) AS upper_name'], $query->getQueryPart('select'));
        static::assertSame($this->connection, $query->getConnection());

        $result = $query->execute();
        static::assertInstanceOf(Result::class, $result);
        static::assertSame([['id' => '1', 'name' => 'a', 'upper_name' => 'A'], ['id' => '2', 'name' => 'b', 'upper_name' => 'B']], $result->fetchAllAssociative());

        $query->resetQueryPart('where');
        static::assertCount(3, $query->executeQuery()->fetchAllAssociative());

        $this->expectException(LogicException::class);
        $query->resetQueryPart('from');
    }

    public function testQueryBuilderKeepsGroupByArrayAndTableAlias(): void
    {
        $names = $this->connection->createQueryBuilder()
            ->select('name')
            ->from('nuevo5_dbal_bridge')
            ->groupBy(['name'])
            ->orderBy('name')
            ->executeQuery()
            ->fetchFirstColumn();
        static::assertSame(['a', 'b', 'c'], $names);

        $affected = $this->connection->createQueryBuilder()
            ->update('nuevo5_dbal_bridge', 'bridge')
            ->set('bridge.name', ':name')
            ->where('bridge.id = :id')
            ->setParameter('name', 'u')
            ->setParameter('id', 1, PDO::PARAM_INT)
            ->execute();
        static::assertSame(1, $affected);

        $affected = $this->connection->createQueryBuilder()
            ->delete('nuevo5_dbal_bridge', 'bridge')
            ->where('bridge.name = :name')
            ->setParameter('name', 'u')
            ->execute();
        static::assertSame(1, $affected);
    }

    public function testExpressionBuilderKeepsAndXAndOrX(): void
    {
        $query = $this->connection->createQueryBuilder();
        $condition = $query->expr()->andX();
        static::assertCount(0, $condition);
        $condition->add($query->expr()->gt('id', '1'));
        $condition->add(null);
        $condition->addMultiple([$query->expr()->orX('name = :b', 'name = :c')]);

        static::assertSame('(id > 1) AND ((name = :b) OR (name = :c))', (string) $condition);

        $names = $query->select('name')
            ->from('nuevo5_dbal_bridge')
            ->where($condition)
            ->andWhere('id < 10')
            ->setParameter('b', 'b')
            ->setParameter('c', 'c')
            ->orderBy('id')
            ->executeQuery()
            ->fetchFirstColumn();
        static::assertSame(['b', 'c'], $names);
    }

    public function testIntegerParameterTypesAreConverted(): void
    {
        static::assertSame(
            ['a', 'c'],
            $this->connection->fetchFirstColumn('SELECT name FROM nuevo5_dbal_bridge WHERE id IN (:ids) ORDER BY id', ['ids' => [1, 3]], ['ids' => 101])
        );
        static::assertSame(
            ['b'],
            $this->connection->fetchFirstColumn('SELECT name FROM nuevo5_dbal_bridge WHERE name IN (:names)', ['names' => ['b', 'x']], ['names' => 102])
        );
        static::assertSame('a', $this->connection->fetchOne('SELECT name FROM nuevo5_dbal_bridge WHERE id = ?', [1], [PDO::PARAM_INT]));
        static::assertSame(1, $this->connection->update('nuevo5_dbal_bridge', ['name' => 'q'], ['id' => 1], [PDO::PARAM_STR, PDO::PARAM_INT]));
        static::assertSame(
            ['q'],
            $this->connection->fetchFirstColumn('SELECT name FROM nuevo5_dbal_bridge WHERE id IN (?)', [[1]], [ArrayParameterType::INTEGER])
        );
        static::assertSame('q', $this->connection->fetchOne('SELECT name FROM nuevo5_dbal_bridge WHERE id = ?', [1], [ParameterType::INTEGER]));
    }

    public function testEveryBridgeIsReportedSeparately(): void
    {
        Deprecation::enableTrackingDeprecations();
        $this->connection->executeUpdate('UPDATE nuevo5_dbal_bridge SET name = name');
        $this->connection->exec('UPDATE nuevo5_dbal_bridge SET name = name');

        $triggered = Deprecation::getTriggeredDeprecations();
        static::assertGreaterThan(0, $triggered[BridgeDeprecation::DOCUMENTATION . '#dbal-connection-executeupdate'] ?? 0);
        static::assertGreaterThan(0, $triggered[BridgeDeprecation::DOCUMENTATION . '#dbal-connection-exec'] ?? 0);
    }

    public function testParameterNamesWithLeadingColonAreAccepted(): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[CoreBridgeGuard::LINK_PARAMETER_COLON] ?? 0;

        // The functional tests forbid the bridge for the core (CoreBridgeGuard); here it is tested on purpose.
        CoreBridgeGuard::allow(function (): void {
            static::assertSame(
                ['b'],
                $this->connection->fetchFirstColumn('SELECT name FROM nuevo5_dbal_bridge WHERE name IN (:names)', [':names' => ['b', 'x']], [':names' => 102])
            );
            static::assertSame('a', $this->connection->fetchOne('SELECT name FROM nuevo5_dbal_bridge WHERE id = :id', [':id' => 1]));
            static::assertSame(
                1,
                (int) $this->connection->executeStatement('UPDATE nuevo5_dbal_bridge SET name = :name WHERE id = :id', [':name' => 'k', ':id' => 1])
            );
            static::assertSame(
                'k',
                $this->connection->createQueryBuilder()
                    ->select('name')
                    ->from('nuevo5_dbal_bridge')
                    ->where('id = :id')
                    ->setParameter(':id', 1)
                    ->executeQuery()
                    ->fetchOne()
            );
        });

        // At least once per call (parameters and types are normalized separately).
        static::assertGreaterThanOrEqual($before + 4, Deprecation::getTriggeredDeprecations()[CoreBridgeGuard::LINK_PARAMETER_COLON] ?? 0);
    }

    public function testCoreUseOfTheColonBridgeFailsTheFunctionalTests(): void
    {
        $line = __LINE__ + 2;
        try {
            $this->connection->fetchOne('SELECT name FROM nuevo5_dbal_bridge WHERE id = :id', [':id' => 1]);
            static::fail('The guard did not reject the parameter name with a leading colon.');
        } catch (LogicException $e) {
            static::assertStringContainsString('passed to the database connection by ' . __FILE__ . ':' . $line, $e->getMessage());
        } finally {
            // Expected violation: do not let it fail the whole run.
            $violations = CoreBridgeGuard::takeViolations(__FILE__);
        }
        static::assertSame([__FILE__ . ':' . $line => 1], $violations);
    }

    public function testSerializedColumnTypesKeepTheFormatOfDbal3(): void
    {
        $platform = $this->connection->getDatabasePlatform();

        $object = new stdClass();
        $object->value = 'a';
        $objectType = Type::getType('object');
        static::assertSame(serialize($object), $objectType->convertToDatabaseValue($object, $platform));
        static::assertEquals($object, $objectType->convertToPHPValue(serialize($object), $platform));
        static::assertSame(5, $objectType->convertToPHPValue('i:5;', $platform));

        $arrayType = Type::getType('array');
        static::assertSame(serialize(['a' => 1]), $arrayType->convertToDatabaseValue(['a' => 1], $platform));
        static::assertSame(['a' => 1], $arrayType->convertToPHPValue('a:1:{s:1:"a";i:1;}', $platform));

        static::assertSame([], Type::getType('json_array')->convertToPHPValue('', $platform));
    }
}
