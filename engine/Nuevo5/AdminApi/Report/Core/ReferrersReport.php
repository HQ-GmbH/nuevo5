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
use Nuevo5\AdminApi\Report\ReportDrill;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Websites the visitors come from.
 */
final class ReferrersReport extends CoreReport
{
    public function __construct(AnalyticsSource $source, private readonly ReferrerHosts $hosts)
    {
        parent::__construct($source);
    }

    public function name(): string
    {
        return 'referrers';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(self::text($language, 'referrers'), self::text($language, 'referrers.hint'), 'visitors', 30, shops: false, note: self::text($language, 'referrers.note'));
    }

    public function load(ReportQuery $query): ReportResult
    {
        $host = ReferrerHosts::expression('referrers.referer');
        $builder = $this->source->builder()
            ->select('COUNT(referrers.id) AS count', $host . ' AS referrer')
            ->from('s_statistics_referer', 'referrers')
            ->andWhere("referrers.referer LIKE 'http%//%'")
            ->groupBy($host);
        $data = $this->source->rows('Shopware_Analytics_VisitedReferrer', AnalyticsSource::period($builder, 'referrers.datum', $query));

        $extra = AnalyticsSource::extraColumns($data[0] ?? [], ['count', 'referrer']);
        $own = $this->hosts->own();
        $rows = [];
        foreach ($data as $source) {
            $name = ReferrerHosts::name((string) $source['referrer']);
            if ($name === null || isset($own[$name])) {
                continue;
            }
            $rows[$name] ??= ['referrer' => $name, 'count' => 0] + AnalyticsSource::extraValues($source, $extra);
            $rows[$name]['count'] += self::int($source['count']);
        }
        $rows = array_values($rows);
        usort($rows, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $count = self::column($query, 'count', 'integer', 'referrerVisits');

        return ReportResult::all(
            [self::column($query, 'referrer', 'text', 'referrer'), $count, ...$extra],
            $rows,
            ['count' => (int) array_sum(array_column($rows, 'count'))],
            new ReportChart(ReportChart::SHARES, 'referrer', [['label' => $count->label, 'columns' => ['count']]]),
            [
                new ReportDrill(ReferrerUrlsReport::NAME, self::text($query->language, 'referrer-urls.drill'), 'referrer'),
                new ReportDrill(ReferrerSearchTermsReport::NAME, self::text($query->language, 'referrer-search-terms.drill'), 'referrer'),
            ]
        );
    }
}
