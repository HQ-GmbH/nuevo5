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
 * Age of the customers that registered in the period and gave their birthday.
 */
final class CustomerAgeReport extends CoreReport
{
    public function name(): string
    {
        return 'customer-age';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(self::text($language, 'customer-age'), self::text($language, 'customer-age.hint'), 'customers', 30, note: self::text($language, 'customer-age.note'));
    }

    public function load(ReportQuery $query): ReportResult
    {
        $age = 'TIMESTAMPDIFF(YEAR, users.birthday, CURDATE())';
        $builder = $this->source->builder()
            ->select($age . ' AS age', 'COUNT(users.id) AS number')
            ->from('s_user', 'users')
            // Earlier years are placeholders of the date field or typing errors
            ->andWhere("users.birthday >= '1900-01-01'")
            ->andWhere('users.birthday <= CURDATE()')
            ->groupBy($age)
            ->orderBy('age');
        AnalyticsSource::shops(AnalyticsSource::period($builder, 'users.firstlogin', $query), 'users.language', $query);
        AnalyticsSource::selectPerShop($builder, 'number', '1', 'users.language', $query);
        $data = $this->source->rows('Shopware_Analytics_AgeOfCustomers', $builder);

        $names = array_map(static fn (string $shopId): string => 'number' . $shopId, ['', ...array_map(strval(...), array_keys($query->comparedShops()))]);
        $extra = AnalyticsSource::extraColumns($data[0] ?? [], ['age', ...$names]);
        $total = array_sum(array_map(self::int(...), array_column($data, 'number')));
        $rows = [];
        foreach ($data as $source) {
            $row = ['age' => self::int($source['age'])];
            foreach ($names as $name) {
                $row[$name] = self::int($source[$name]);
            }
            $row['percent'] = self::percent(self::int($source['number']), $total);
            $rows[] = $row + AnalyticsSource::extraValues($source, $extra);
        }
        $number = self::column($query, 'number', 'integer', 'customers');

        return ReportResult::all(
            [
                self::column($query, 'age', 'integer', 'age'),
                $number,
                self::column($query, 'percent', 'percent', 'share'),
                ...self::shopColumns($query, $number),
                ...$extra,
            ],
            $rows,
            ['number' => $total],
            new ReportChart(ReportChart::COLUMNS, 'age', [self::measure($query, $number)])
        );
    }
}
