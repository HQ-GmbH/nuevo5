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

namespace Nuevo5\AdminApi\Report\Core;

use InvalidArgumentException;
use Nuevo5\AdminApi\Report\AnalyticsSource;
use Nuevo5\AdminApi\Report\ReportChart;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Number and value of abandoned carts, for each day or month. Shown on the page of cancelled orders, not in the catalogue.
 * One service for each step.
 */
final class BasketsReport extends BasketReport
{
    /**
     * Name of the report => type of the first column, column to group by
     */
    private const KINDS = [
        'baskets-daily' => ['day', 'DATE(basket.datum)'],
        'baskets-monthly' => ['month', "DATE_FORMAT(basket.datum, '%Y-%m')"],
    ];

    /**
     * @param key-of<self::KINDS> $kind
     */
    public function __construct(AnalyticsSource $source, private readonly string $kind)
    {
        if (!isset(self::KINDS[$kind])) {
            throw new InvalidArgumentException(sprintf('Unknown report "%s".', $kind));
        }
        parent::__construct($source);
    }

    public function name(): string
    {
        return $this->kind;
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'baskets'),
            self::text($language, 'baskets.hint'),
            'visitors',
            shops: false,
            amounts: true,
            maxDays: self::KINDS[$this->kind][0] === 'day' ? ReportInfo::MAX_DAYS_DAILY : ReportInfo::MAX_DAYS,
            listed: false,
            note: self::text($language, 'baskets.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        [$type, $key] = self::KINDS[$this->kind];
        $builder = $this->baskets($query)
            ->select($key . ' AS groupKey', 'COUNT(DISTINCT basket.sessionID) AS baskets', 'SUM(basket.quantity) AS quantity', 'SUM(' . self::value($query) . ') AS amount')
            ->groupBy($key);
        // A cart that was filled on two days counts on both, but only once in the period
        $all = $this->baskets($query)->select('COUNT(DISTINCT basket.sessionID) AS baskets');
        $data = self::by('groupKey', $this->source->rows('Nuevo5_CancelledOrders_Baskets', $builder));
        $number = self::int($this->source->rows('Nuevo5_CancelledOrders_BasketsTotal', $all)[0]['baskets'] ?? 0);

        $extra = AnalyticsSource::extraColumns(reset($data) ?: [], ['groupKey', 'baskets', 'quantity', 'amount']);
        $rows = [];
        foreach ($type === 'day' ? $query->days() : $query->months() as $step) {
            $source = $data[$step] ?? [];
            $rows[] = ['name' => $step] + self::figures(self::int($source['baskets'] ?? 0), self::money($source['amount'] ?? 0), self::int($source['quantity'] ?? 0)) + AnalyticsSource::extraValues($source, $extra);
        }

        $baskets = self::column($query, 'baskets', 'integer', 'baskets');
        $amount = self::amountColumn($query, 'amount', 'basketAmount', 'basketAmount.help');
        $average = self::amountColumn($query, 'average', 'basketAverage', 'basketAverage.help');
        $price = self::amountColumn($query, 'price', 'basketPrice', 'basketPrice.help');

        return ReportResult::all(
            [
                self::column($query, 'name', $type, $type === 'day' ? 'day' : 'month.column'),
                $baskets,
                $amount,
                $average,
                self::column($query, 'quantity', 'integer', 'basketQuantity'),
                $price,
                ...$extra,
            ],
            $rows,
            self::figures($number, self::money(self::sum($rows, 'amount')), (int) self::sum($rows, 'quantity')),
            new ReportChart($type === 'day' ? ReportChart::LINES : ReportChart::COLUMNS, 'name', [
                ['label' => $baskets->label, 'columns' => ['baskets']],
                ['label' => $amount->label, 'columns' => ['amount']],
                ['label' => $average->label, 'columns' => ['average']],
                ['label' => $price->label, 'columns' => ['price']],
            ])
        );
    }

    /**
     * @return array{baskets: int, amount: float, average: float|null, quantity: int, price: float|null}
     */
    private static function figures(int $baskets, float $amount, int $quantity): array
    {
        return ['baskets' => $baskets, 'amount' => $amount, 'average' => self::average($amount, $baskets), 'quantity' => $quantity, 'price' => self::average($amount, $quantity)];
    }
}
