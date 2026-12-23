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
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Pages of a website the visitors come from.
 */
final class ReferrerUrlsReport extends ReferrerDetailReport
{
    public const NAME = 'referrer-urls';

    public function name(): string
    {
        return self::NAME;
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(self::text($language, 'referrer-urls'), self::text($language, 'referrer-urls.hint'), 'visitors', 31, shops: false, listed: false, logged: true);
    }

    public function load(ReportQuery $query): ReportResult
    {
        $names = ['referrer', 'count'];
        $page = $this->source->page('Shopware_Analytics_ReferrerUrls', $this->addresses($query), $query, array_combine($names, $names), ['-count', 'referrer'], ['count']);
        $extra = AnalyticsSource::extraColumns($page['rows'][0] ?? [], $names);
        $rows = [];
        foreach ($page['rows'] as $source) {
            $rows[] = ['referrer' => (string) $source['referrer'], 'count' => self::int($source['count'])] + AnalyticsSource::extraValues($source, $extra);
        }
        $count = self::column($query, 'count', 'integer', 'referrerVisits');

        return ReportResult::page(
            [self::column($query, 'referrer', 'url', 'referrerUrl'), $count, ...self::unsortable($extra)],
            $rows,
            $page['total'],
            ['count' => (int) $page['sums']['count']],
            self::topChart($query, 'referrer', $count),
            [],
            self::websitePath($query)
        );
    }
}
