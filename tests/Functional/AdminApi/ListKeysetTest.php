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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Symfony\Component\HttpFoundation\Request;

/**
 * Keyset pagination of the Admin API lists against the database: walking a list with "after" returns the same rows
 * in the same order as the pages with "page", also for columns with NULL values and mixed directions.
 */
class ListKeysetTest extends TestCase
{
    use ContainerTrait;

    private const LIMIT = 7;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        static::assertGreaterThan(self::LIMIT * 2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_plugins'), 'The test needs a few pages of plugins.');
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function sorts(): iterable
    {
        yield 'name' => ['name'];
        yield 'descending, with duplicates' => ['-active,name'];
        // installation_date and version are NULL or equal for many plugins: ties and NULL values
        yield 'nullable ascending' => ['installedAt'];
        yield 'nullable descending' => ['-installedAt'];
        yield 'mixed' => ['active,-installedAt,source'];
    }

    #[DataProvider('sorts')]
    public function testKeysetPagesMatchOffsetPages(string $sort): void
    {
        $byPage = [];
        $page = 1;
        do {
            $result = $this->list(['sort' => $sort, 'limit' => (string) self::LIMIT, 'page' => (string) $page]);
            $byPage = array_merge($byPage, array_column($result['data'], 'id'));
            ++$page;
        } while (\count($result['data']) === self::LIMIT);

        $byCursor = [];
        $after = null;
        $requests = 0;
        do {
            $result = $this->list(['sort' => $sort, 'limit' => (string) self::LIMIT] + ($after !== null ? ['after' => $after] : []));
            static::assertSame(\count($byPage), $result['meta']['total']);
            $byCursor = array_merge($byCursor, array_column($result['data'], 'id'));
            $after = $result['meta']['next'];
            static::assertLessThan(1000, ++$requests);
        } while ($after !== null);

        static::assertSame($byPage, $byCursor);
        static::assertCount(\count($byPage), array_unique($byCursor));
    }

    /**
     * The page found by its keys first must be the one of the whole query, on every page and with filter and search.
     */
    #[DataProvider('sorts')]
    public function testKeysFirstReadsTheSameRows(string $sort): void
    {
        foreach ([[], ['filter' => ['active' => 'true']], ['q' => 'a'], ['q' => 'no plugin has this name']] as $condition) {
            $after = null;
            foreach (['1', '2', '50'] as $page) {
                $parameters = $condition + ['sort' => $sort, 'limit' => (string) self::LIMIT];
                $whole = $this->list($parameters + ['page' => $page]);
                static::assertSame($whole, $this->list($parameters + ['page' => $page], true));
                if ($after !== null) {
                    static::assertSame($whole['data'], $this->list($parameters + ['after' => $after], true)['data']);
                }
                $after = $page === '1' ? $whole['meta']['next'] : null;
            }
        }
    }

    public function testRowsOfTheSameValueFollowTheDirectionOfTheSort(): void
    {
        foreach (['ASC' => 'active', 'DESC' => '-active'] as $direction => $sort) {
            $expected = $this->connection->fetchFirstColumn("SELECT id FROM s_core_plugins ORDER BY active $direction, id $direction LIMIT 20");
            static::assertSame(array_map('intval', $expected), array_column($this->list(['sort' => $sort, 'limit' => '20'])['data'], 'id'));
        }
    }

    /**
     * Without a further column after a unique one the database reads the page from the index.
     */
    public function testUniqueColumnEndsTheOrder(): void
    {
        foreach (['number' => 'v.ordernumber ASC', '-number,name' => 'v.ordernumber DESC', '-id' => 'v.id DESC', 'name' => 'v.additionaltext ASC, v.id ASC'] as $sort => $order) {
            $definition = new ListDefinition([
                new ListColumn('id', 'v.id', ListColumn::TYPE_INTEGER),
                new ListColumn('number', 'v.ordernumber', unique: true),
                new ListColumn('name', 'v.additionaltext'),
            ], 'number', 'v.id');
            $builder = $this->connection->createQueryBuilder()->select('v.id')->from('s_articles_details', 'v');
            $query = $definition->parse(Request::create('/x', 'GET', ['sort' => $sort, 'limit' => '5']));
            $definition->apply($builder, $query);
            static::assertStringEndsWith('ORDER BY ' . $order . ' LIMIT 5', $builder->getSQL());

            // The cursor works for these orders as well
            $first = $builder->executeQuery()->fetchAllAssociative();
            $next = ListDefinition::result([], 0, $query, $first)['meta']['next'];
            static::assertNotNull($next);
            $builder = $this->connection->createQueryBuilder()->select('v.id')->from('s_articles_details', 'v');
            $definition->apply($builder, $definition->parse(Request::create('/x', 'GET', ['sort' => $sort, 'limit' => '5', 'after' => $next])), true);
            $expected = $this->connection->fetchFirstColumn('SELECT v.id FROM s_articles_details v ORDER BY ' . $order . ' LIMIT 5 OFFSET 5');
            static::assertSame(array_map('intval', $expected), array_map('intval', $builder->executeQuery()->fetchFirstColumn()));
        }
    }

    /**
     * Finding the page first gives the same rows and the same total, whatever is sorted, filtered and searched.
     */
    public function testKeysFirstChangesNoAnswer(): void
    {
        $definition = new ListDefinition([
            new ListColumn('number', 'd.ordernumber', searchable: true, unique: true),
            new ListColumn('name', 'a.name', searchable: true),
            new ListColumn('main', '(d.kind = 1)', ListColumn::TYPE_BOOLEAN, sortable: false),
            new ListColumn('active', 'a.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('inStock', 'd.instock', ListColumn::TYPE_INTEGER),
        ], 'number', 'd.id');
        $list = function (array $parameters, bool $keysFirst) use ($definition): array {
            $builder = $this->connection->createQueryBuilder()->select('d.id')->from('s_articles_details', 'd')
                ->innerJoin('d', 's_articles', 'a', 'a.id = d.articleID');
            $total = $definition->apply($builder, $definition->parse(Request::create('/x', 'GET', $parameters + ['limit' => '7'])), $keysFirst);

            return [$total, array_map('intval', $builder->executeQuery()->fetchFirstColumn())];
        };

        $total = $list([], true)[0];
        static::assertGreaterThan(14, $total);
        foreach (['number', '-number', 'name', '-inStock,name'] as $sort) {
            foreach ([[], ['main' => 'true'], ['main' => 'false', 'inStock' => ['gt' => '0']], ['active' => 'true'], ['active' => 'true', 'main' => 'true'], ['inStock' => ['lt' => '-99999']]] as $filter) {
                foreach ([[], ['q' => 'e'], ['q' => 'no-article-has-this'], ['page' => '2'], ['page' => (string) $total]] as $further) {
                    $parameters = ['sort' => $sort, 'filter' => $filter] + $further;
                    static::assertSame($list($parameters, false), $list($parameters, true), json_encode($parameters, JSON_THROW_ON_ERROR));
                }
            }
        }
    }

    public function testCursorKeepsFilters(): void
    {
        $first = $this->list(['sort' => 'name', 'limit' => '2', 'filter' => ['active' => 'false']]);
        static::assertNotNull($first['meta']['next']);
        $second = $this->list(['sort' => 'name', 'limit' => '2', 'filter' => ['active' => 'false'], 'after' => $first['meta']['next']]);

        $expected = $this->connection->fetchFirstColumn('SELECT id FROM s_core_plugins WHERE active = 0 ORDER BY name, id LIMIT 2 OFFSET 2');
        static::assertSame(array_map('intval', $expected), array_column($second['data'], 'id'));
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    private function list(array $parameters, bool $keysFirst = false): array
    {
        $definition = new ListDefinition([
            new ListColumn('name', 'p.name', searchable: true),
            new ListColumn('active', 'p.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('installedAt', 'p.installation_date', ListColumn::TYPE_DATETIME),
            new ListColumn('source', 'p.source'),
        ], 'name', 'p.id');
        $query = $definition->parse(Request::create('/x', 'GET', $parameters));
        $builder = $this->connection->createQueryBuilder()->select('p.id')->from('s_core_plugins', 'p');
        $total = $definition->apply($builder, $query, $keysFirst);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(static fn (array $row): array => ['id' => (int) $row['id']], $rows), $total, $query, $rows);
    }
}
