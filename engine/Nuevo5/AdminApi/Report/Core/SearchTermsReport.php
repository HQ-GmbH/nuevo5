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
 * What visitors have searched for in the shop.
 */
final class SearchTermsReport extends CoreReport
{
    public function name(): string
    {
        return 'search-terms';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'search-terms'),
            self::text($language, 'search-terms.hint'),
            'visitors',
            50,
            note: self::text($language, 'search-terms.note'),
            logged: true,
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $builder = $this->source->builder()
            ->select(
                'search.searchterm',
                'COUNT(search.searchterm) AS countRequests',
                'MAX(search.results) AS countResults',
                "GROUP_CONCAT(DISTINCT shops.name ORDER BY shops.name SEPARATOR ', ') AS shop"
            )
            ->from('s_statistics_search', 'search')
            ->leftJoin('search', 's_core_shops', 'shops', 'search.shop_id = shops.id')
            ->groupBy('search.searchterm');
        AnalyticsSource::shops(AnalyticsSource::period($builder, 'search.datum', $query), 'search.shop_id', $query);
        $names = ['searchterm', 'countRequests', 'countResults', 'shop'];
        $page = $this->source->page('Shopware_Analytics_SearchTerms', $builder, $query, array_combine($names, $names), ['-countRequests', 'searchterm'], ['countRequests']);

        $extra = AnalyticsSource::extraColumns($page['rows'][0] ?? [], $names);
        $rows = [];
        foreach ($page['rows'] as $source) {
            $rows[] = [
                'searchterm' => (string) $source['searchterm'],
                'countRequests' => self::int($source['countRequests']),
                'countResults' => self::int($source['countResults']),
                'shop' => $source['shop'] === null ? null : (string) $source['shop'],
            ] + AnalyticsSource::extraValues($source, $extra);
        }
        $requests = self::column($query, 'countRequests', 'integer', 'searches');

        return ReportResult::page(
            [
                self::column($query, 'searchterm', 'text', 'searchTerm'),
                $requests,
                self::column($query, 'countResults', 'integer', 'searchResults'),
                self::column($query, 'shop', 'text', 'shops'),
                ...self::unsortable($extra),
            ],
            $rows,
            $page['total'],
            ['countRequests' => (int) $page['sums']['countRequests']],
            self::topChart($query, 'searchterm', $requests)
        );
    }
}
