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

namespace Nuevo5\AdminApi\Report;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Enlight_Event_EventManager;
use Shopware\Models\Analytics\Repository;

/**
 * Queries of the reports of nuevo5. Every query passes the filter event of the classic module "analytics"
 * ("Shopware_Analytics_…") before it runs: with the query builder as value, the same aliases of the tables and
 * {@see Repository} as "subject", so conditions of plugins apply here as well. Columns a plugin adds to the query appear at
 * the end of the table ({@see extraColumns()}).
 *
 * Differences to the classic queries (docs/backend/reports.md): the period is compared with the plain column, so that the
 * index on the order time is used; the chosen shops limit the figures; amounts are always in the default currency.
 */
class AnalyticsSource
{
    /**
     * Without orders that were never completed (-1) and cancelled ones (4)
     */
    public const VALID_ORDERS = 'orders.status NOT IN (-1, 4)';

    private const FACTOR = 'CASE WHEN orders.currencyFactor > 0 THEN orders.currencyFactor ELSE 1 END';

    private ?Repository $subject = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly Enlight_Event_EventManager $events,
    ) {
    }

    public function builder(): QueryBuilder
    {
        return $this->connection->createQueryBuilder();
    }

    /**
     * Query on the completed orders of the period and the shops, table alias "orders".
     */
    public function orders(ReportQuery $query): QueryBuilder
    {
        $builder = $this->builder()->from('s_order', 'orders')->where(self::VALID_ORDERS);

        return self::period(self::shops($builder, 'orders.language', $query), 'orders.ordertime', $query);
    }

    /**
     * Turnover of whole orders with shipping costs, in the default currency.
     */
    public static function amount(ReportQuery $query): string
    {
        return ($query->net ? 'orders.invoice_amount_net' : 'orders.invoice_amount') . ' / ' . self::FACTOR;
    }

    /**
     * Turnover of order positions (alias "details") without shipping costs, in the default currency. Orders with net prices
     * and tax-free orders store net prices in the positions, the others gross prices.
     */
    public static function positionAmount(ReportQuery $query): string
    {
        $tax = $query->net
            ? '/ CASE WHEN orders.taxfree = 0 AND orders.net = 0 THEN 1 + details.tax_rate / 100 ELSE 1 END'
            : '* CASE WHEN orders.taxfree = 0 AND orders.net = 1 THEN 1 + details.tax_rate / 100 ELSE 1 END';

        return 'details.price * details.quantity ' . $tax . ' / ' . self::FACTOR;
    }

    /**
     * @param string $column column with a date or a time
     */
    public static function period(QueryBuilder $builder, string $column, ReportQuery $query): QueryBuilder
    {
        return $builder
            ->andWhere($column . ' >= :fromDate')
            ->andWhere($column . ' < :toDate')
            ->setParameter('fromDate', $query->from->format('Y-m-d'))
            ->setParameter('toDate', $query->until->format('Y-m-d'));
    }

    /**
     * Limits the query to the chosen shops, language shops count on their own.
     */
    public static function shops(QueryBuilder $builder, string $column, ReportQuery $query): QueryBuilder
    {
        if ($query->shops !== []) {
            // As text: s_order.language and s_user.language are text columns
            $builder->andWhere($column . ' IN (:shopIds)')
                ->setParameter('shopIds', array_map(strval(...), array_keys($query->shops)), ArrayParameterType::STRING);
        }

        return $builder;
    }

    /**
     * Adds "<name><shop id>" for every compared shop: the sum of the expression over the rows of the shop.
     */
    public static function selectPerShop(QueryBuilder $builder, string $name, string $expression, string $shopColumn, ReportQuery $query): void
    {
        foreach (array_keys($query->comparedShops()) as $shopId) {
            $builder->addSelect(sprintf("SUM(CASE WHEN %s = '%d' THEN %s ELSE 0 END) AS %s%2\$d", $shopColumn, $shopId, $expression, $name));
        }
    }

    /**
     * All rows of the query after the filter event.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $event, QueryBuilder $builder): array
    {
        return $this->filter($event, $builder)->executeQuery()->fetchAllAssociative();
    }

    /**
     * One page of the query after the filter event, with the number of all rows and the sums over all of them.
     *
     * @param array<string, string> $sortable name of a report column => name in the query
     * @param list<string>          $order    columns of the query, "-" in front for descending; also makes the order unique
     * @param list<string>          $sums     names in the query
     *
     * @return array{rows: list<array<string, mixed>>, total: int, sums: array<string, float>}
     */
    public function page(string $event, QueryBuilder $builder, ReportQuery $query, array $sortable, array $order, array $sums = []): array
    {
        $builder = $this->filter($event, $builder);
        if ($query->sort !== null && isset($sortable[$query->sort])) {
            array_unshift($order, ($query->descending ? '-' : '') . $sortable[$query->sort]);
        }
        $orderBy = [];
        foreach ($order as $column) {
            $orderBy += [ltrim($column, '-') => 'report.`' . ltrim($column, '-') . '`' . (str_starts_with($column, '-') ? ' DESC' : ' ASC')];
        }
        $select = 'report.*, COUNT(*) OVER () AS nv5_total';
        foreach ($sums as $name) {
            $select .= sprintf(', SUM(report.`%s`) OVER () AS nv5_sum_%1$s', $name);
        }
        $read = fn (int $limit, int $offset): array => $this->connection->executeQuery(
            sprintf('SELECT %s FROM (%s) report ORDER BY %s LIMIT %d OFFSET %d', $select, $builder->getSQL(), implode(', ', $orderBy), $limit, $offset),
            $builder->getParameters(),
            $builder->getParameterTypes()
        )->fetchAllAssociative();
        $rows = $read($query->limit, $query->offset);
        // A page behind the last one has no row that could carry the number and the sums
        $first = $rows[0] ?? ($query->offset > 0 ? $read(1, 0)[0] ?? [] : []);

        $total = (int) ($first['nv5_total'] ?? 0);
        $values = [];
        foreach ($sums as $name) {
            $values[$name] = (float) ($first['nv5_sum_' . $name] ?? 0);
        }
        foreach ($rows as &$row) {
            $row = array_filter($row, static fn (string $key): bool => !str_starts_with($key, 'nv5_'), ARRAY_FILTER_USE_KEY);
        }

        return ['rows' => $rows, 'total' => $total, 'sums' => $values];
    }

    /**
     * Columns a plugin has added to the query: under their name in the query, as there is no other text for them.
     *
     * @param array<string, mixed> $row   any row of the query
     * @param list<string>         $known names the report itself has selected
     *
     * @return list<ReportColumn>
     */
    public static function extraColumns(array $row, array $known): array
    {
        $columns = [];
        foreach ($row as $name => $value) {
            if (!\in_array($name, $known, true)) {
                $columns[] = new ReportColumn($name, is_numeric($value) ? 'decimal' : 'text', $name);
            }
        }

        return $columns;
    }

    /**
     * Values of the columns of plugins for a row of the report.
     *
     * @param array<string, mixed> $row
     * @param list<ReportColumn>   $columns
     *
     * @return array<string, string|float|null>
     */
    public static function extraValues(array $row, array $columns): array
    {
        $values = [];
        foreach ($columns as $column) {
            $value = $row[$column->name] ?? null;
            if ($column->type === 'decimal') {
                $values[$column->name] = is_numeric($value) ? (float) $value : null;
            } else {
                $values[$column->name] = \is_scalar($value) ? (string) $value : null;
            }
        }

        return $values;
    }

    private function filter(string $event, QueryBuilder $builder): QueryBuilder
    {
        $this->subject ??= new Repository($this->connection, $this->events);
        $filtered = $this->events->filter($event, $builder, ['subject' => $this->subject]);

        return $filtered instanceof QueryBuilder ? $filtered : $builder;
    }
}
