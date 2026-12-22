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

use Nuevo5\AdminApi\Report\AnalyticsSource;
use Nuevo5\AdminApi\Report\ReportChart;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Turnover of the partner programme.
 */
final class PartnersReport extends CoreReport
{
    public function name(): string
    {
        return 'partners';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(self::text($language, 'partners'), self::text($language, 'partners.hint'), 'turnover', 100, amounts: true, note: self::text($language, 'amount.note'));
    }

    public function load(ReportQuery $query): ReportResult
    {
        $builder = $this->source->orders($query)
            ->select(
                'orders.partnerID AS trackingCode',
                'MAX(partners.company) AS partner',
                'COUNT(orders.id) AS orderCount',
                'SUM(' . AnalyticsSource::amount($query) . ') AS turnover'
            )
            ->leftJoin('orders', 's_emarketing_partner', 'partners', 'partners.idcode = orders.partnerID')
            ->andWhere("orders.partnerID != ''")
            ->groupBy('orders.partnerID');
        $data = $this->source->rows('Shopware_Analytics_PartnerRevenue', $builder);

        $extra = AnalyticsSource::extraColumns($data[0] ?? [], ['trackingCode', 'partner', 'orderCount', 'turnover']);
        $rows = [];
        foreach ($data as $source) {
            $code = (string) $source['trackingCode'];
            $row = [
                // A deleted partner is only known by the code
                'partner' => trim((string) $source['partner']) !== '' ? (string) $source['partner'] : $code,
                'trackingCode' => $code,
                'orderCount' => self::int($source['orderCount']),
                'turnover' => self::money($source['turnover']),
            ];
            $row['average'] = self::average($row['turnover'], $row['orderCount']);
            $rows[] = $row + AnalyticsSource::extraValues($source, $extra);
        }
        usort($rows, static fn (array $a, array $b): int => $b['turnover'] <=> $a['turnover']);

        $orderCount = self::column($query, 'orderCount', 'integer', 'orders');
        $turnover = self::amountColumn($query, 'turnover', 'turnover');
        $totals = [
            'orderCount' => (int) array_sum(array_column($rows, 'orderCount')),
            'turnover' => self::money(array_sum(array_column($rows, 'turnover'))),
        ];
        $totals['average'] = self::average($totals['turnover'], $totals['orderCount']);

        return ReportResult::all(
            [
                self::column($query, 'partner', 'text', 'partners.column'),
                self::column($query, 'trackingCode', 'text', 'trackingCode'),
                $orderCount,
                $turnover,
                self::amountColumn($query, 'average', 'average', 'average.help'),
                ...$extra,
            ],
            $rows,
            $totals,
            new ReportChart(ReportChart::SHARES, 'partner', [
                ['label' => $turnover->label, 'columns' => ['turnover']],
                ['label' => $orderCount->label, 'columns' => ['orderCount']],
            ])
        );
    }
}
