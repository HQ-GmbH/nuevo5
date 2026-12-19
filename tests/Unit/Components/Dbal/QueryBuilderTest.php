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

namespace Shopware\Tests\Unit\Components\Dbal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\DBAL\ParameterType;
use Doctrine\Deprecations\Deprecation;
use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Components\Dbal\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QueryBuilderTest extends TestCase
{
    private const DELETE_ALIAS_LINK = BridgeDeprecation::DOCUMENTATION . '#dbal-querybuilder-alias-delete';

    public function testDeleteWithoutAliasKeepsSingleTableForm(): void
    {
        $query = $this->createQueryBuilder()
            ->delete('s_test')
            ->where('id = :id')
            ->setParameter('id', 5, ParameterType::INTEGER);

        static::assertSame('DELETE FROM s_test WHERE id = :id', $query->getSQL());
        static::assertSame(['id' => 5], $query->getParameters());
    }

    public function testDeleteWithAliasUsesMultipleTableForm(): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[self::DELETE_ALIAS_LINK] ?? 0;

        $query = $this->createQueryBuilder()
            ->delete('s_test', 'test')
            ->where('test.name = :name')
            ->andWhere('test.id IN (:ids)')
            ->setParameter('name', 'a')
            ->setParameter('ids', [1, 2], ArrayParameterType::INTEGER);

        static::assertSame('DELETE test FROM s_test test WHERE (test.name = :name) AND (test.id IN (:ids))', $query->getSQL());
        static::assertSame(['name' => 'a', 'ids' => [1, 2]], $query->getParameters());
        static::assertSame($before + 1, Deprecation::getTriggeredDeprecations()[self::DELETE_ALIAS_LINK] ?? 0);
    }

    public function testDeleteWithAliasWithoutCondition(): void
    {
        static::assertSame('DELETE test FROM s_test test', $this->createQueryBuilder()->delete('s_test', 'test')->getSQL());
    }

    public function testDeleteWithEmptyAliasKeepsSingleTableForm(): void
    {
        static::assertSame('DELETE FROM s_test', $this->createQueryBuilder()->delete('s_test', '')->getSQL());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tableWithAliasProvider(): iterable
    {
        yield 'table alias' => ['s_test test', 'DELETE test FROM s_test test WHERE test.id = :id'];
        yield 'table AS alias' => ['s_test AS test', 'DELETE test FROM s_test test WHERE test.id = :id'];
        yield 'lower case as' => ['s_test as test', 'DELETE test FROM s_test test WHERE test.id = :id'];
        yield 'surrounding whitespace' => ['  s_test   test ', 'DELETE test FROM s_test test WHERE test.id = :id'];
        yield 'database and table' => ['shop.s_test test', 'DELETE test FROM shop.s_test test WHERE test.id = :id'];
    }

    #[DataProvider('tableWithAliasProvider')]
    public function testDeleteWithAliasInTableUsesMultipleTableFormWithoutDeprecation(string $table, string $expected): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[self::DELETE_ALIAS_LINK] ?? 0;

        $query = $this->createQueryBuilder()
            ->delete($table)
            ->where('test.id = :id')
            ->setParameter('id', 3, ParameterType::INTEGER);

        static::assertSame($expected, $query->getSQL());
        static::assertSame(['id' => 3], $query->getParameters());
        static::assertSame($before, Deprecation::getTriggeredDeprecations()[self::DELETE_ALIAS_LINK] ?? 0);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherTableExpressionProvider(): iterable
    {
        yield 'alias AS only' => ['s_test AS'];
        yield 'three words' => ['s_test test other'];
        yield 'quoted table' => ['`s_test` test'];
        yield 'alias starting with digit' => ['s_test 1test'];
    }

    #[DataProvider('otherTableExpressionProvider')]
    public function testDeleteWithOtherTableExpressionIsPassedThrough(string $table): void
    {
        static::assertSame('DELETE FROM ' . $table, $this->createQueryBuilder()->delete($table)->getSQL());
    }

    public function testDeleteWithAliasKeepsComments(): void
    {
        $query = $this->createQueryBuilder()
            ->delete('s_test', 'test')
            ->where('test.id = 1')
            ->addComment('cleanup');

        static::assertSame("-- cleanup\n\nDELETE test FROM s_test test WHERE test.id = 1", $query->getSQL());
    }

    public function testDeleteWithoutAliasAfterDeleteWithAlias(): void
    {
        $query = $this->createQueryBuilder()->delete('s_test', 'test');
        $query->delete('s_other');

        static::assertSame('DELETE FROM s_other', $query->getSQL());
    }

    public function testUpdateAfterDeleteWithAliasIsNotChanged(): void
    {
        $query = $this->createQueryBuilder()->delete('s_test', 'test');
        $query->update('s_test')->set('id', '1');

        static::assertSame('UPDATE s_test SET id = 1', $query->getSQL());
    }

    public function testUpdateWithAliasKeepsAlias(): void
    {
        $query = $this->createQueryBuilder()
            ->update('s_test', 'test')
            ->set('test.name', ':name')
            ->where('test.id = :id')
            ->setParameter('name', 'u')
            ->setParameter('id', 1, ParameterType::INTEGER);

        static::assertSame('UPDATE s_test test SET test.name = :name WHERE test.id = :id', $query->getSQL());
    }

    private function createQueryBuilder(): QueryBuilder
    {
        return new QueryBuilder(static::createStub(DbalConnection::class));
    }
}
