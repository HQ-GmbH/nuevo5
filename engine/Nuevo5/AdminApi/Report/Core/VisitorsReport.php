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
 * Visitors and opened pages of each day, by device.
 */
final class VisitorsReport extends CoreReport
{
    private const DEVICES = ['desktop', 'tablet', 'mobile'];

    public function name(): string
    {
        return 'visitors';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'visitors'),
            self::text($language, 'visitors.hint'),
            'visitors',
            10,
            maxDays: ReportInfo::MAX_DAYS_DAILY,
            note: self::text($language, 'visitors.note'),
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $builder = $this->source->builder()
            ->select('visitors.datum', 'SUM(visitors.uniquevisits) AS totalVisits', 'SUM(visitors.pageimpressions) AS totalImpressions')
            ->from('s_statistics_visitors', 'visitors')
            ->leftJoin('visitors', 's_core_shops', 'shops', 'visitors.shopID = shops.id')
            ->groupBy('visitors.datum');
        $names = ['totalVisits', 'totalImpressions'];
        $byDevice = [];
        foreach (['Visits' => 'visitors.uniquevisits', 'Impressions' => 'visitors.pageimpressions'] as $suffix => $value) {
            foreach (self::DEVICES as $device) {
                $builder->addSelect(sprintf("SUM(CASE WHEN visitors.deviceType = '%s' THEN %s ELSE 0 END) AS %1\$s%s", $device, $value, $suffix));
                $names[] = $byDevice[$suffix][] = $device . $suffix;
            }
        }
        AnalyticsSource::shops(AnalyticsSource::period($builder, 'visitors.datum', $query), 'visitors.shopID', $query);
        AnalyticsSource::selectPerShop($builder, 'totalVisits', 'visitors.uniquevisits', 'visitors.shopID', $query);
        AnalyticsSource::selectPerShop($builder, 'totalImpressions', 'visitors.pageimpressions', 'visitors.shopID', $query);
        $data = self::by('datum', $this->source->rows('Shopware_Analytics_VisitorImpressions', $builder));

        $fields = $names;
        foreach (array_keys($query->comparedShops()) as $shopId) {
            array_push($fields, 'totalVisits' . $shopId, 'totalImpressions' . $shopId);
        }
        $extra = AnalyticsSource::extraColumns(reset($data) ?: [], ['datum', ...$fields]);
        $rows = [];
        foreach ($query->days() as $day) {
            $row = ['date' => $day];
            foreach ($fields as $name) {
                $row[$name] = self::int($data[$day][$name] ?? 0);
            }
            $rows[] = $row + AnalyticsSource::extraValues($data[$day] ?? [], $extra);
        }

        $visits = self::column($query, 'totalVisits', 'integer', 'visits');
        $impressions = self::column($query, 'totalImpressions', 'integer', 'impressions');
        $columns = [self::column($query, 'date', 'day', 'day'), $visits];
        foreach ($byDevice['Visits'] as $index => $name) {
            $columns[] = self::column($query, $name, 'integer', 'visits.' . self::DEVICES[$index]);
        }
        $columns[] = $impressions;
        foreach ($byDevice['Impressions'] as $index => $name) {
            $columns[] = self::column($query, $name, 'integer', 'impressions.' . self::DEVICES[$index]);
        }
        $totals = [];
        foreach ($names as $name) {
            $totals[$name] = (int) array_sum(array_column($rows, $name));
        }

        return ReportResult::all(
            [...$columns, ...self::shopColumns($query, $visits), ...self::shopColumns($query, $impressions), ...$extra],
            $rows,
            $totals,
            new ReportChart(ReportChart::LINES, 'date', [
                self::measure($query, $visits),
                self::measure($query, $impressions),
                ['label' => self::text($query->language, 'visitsByDevice'), 'columns' => $byDevice['Visits']],
            ])
        );
    }
}
