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

use Nuevo5\AdminApi\Report\ReportChart;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Search terms in the addresses of a search engine or another website the visitors come from.
 */
final class ReferrerSearchTermsReport extends ReferrerDetailReport
{
    public const NAME = 'referrer-search-terms';

    /**
     * Different addresses that are searched for terms, the most frequent ones
     */
    private const MAX_ADDRESSES = 50000;

    /**
     * Parameters that hold the search term at the usual search engines and shops
     */
    private const TERM = '#[?&](?:[qp]|query|highlight|encquery|url|field-keywords|as_q|sucheall|satitle|KW)=([^&\#]+)#i';

    public function name(): string
    {
        return self::NAME;
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'referrer-search-terms'),
            self::text($language, 'referrer-search-terms.hint'),
            'visitors',
            32,
            shops: false,
            listed: false,
            note: self::text($language, 'referrer-search-terms.note'),
            logged: true,
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        $builder = $this->addresses($query)
            ->andWhere("referrers.referer LIKE '%=%'")
            ->orderBy('count', 'DESC')
            ->setMaxResults(self::MAX_ADDRESSES);
        $terms = [];
        foreach ($this->source->rows('Shopware_Analytics_ReferrerSearchTerms', $builder) as $source) {
            $term = self::term((string) $source['referrer']);
            if ($term !== null) {
                $terms[$term] = ($terms[$term] ?? 0) + self::int($source['count']);
            }
        }
        arsort($terms);
        $rows = [];
        foreach ($terms as $term => $number) {
            $rows[] = ['keyword' => (string) $term, 'count' => $number];
        }
        $count = self::column($query, 'count', 'integer', 'referrerVisits');

        return ReportResult::all(
            [self::column($query, 'keyword', 'text', 'searchTerm'), $count],
            $rows,
            ['count' => (int) array_sum($terms)],
            new ReportChart(ReportChart::SHARES, 'keyword', [['label' => $count->label, 'columns' => ['count']]]),
            [],
            self::websitePath($query)
        );
    }

    /**
     * Search term of an address in lower case, null if there is none.
     */
    public static function term(string $address): ?string
    {
        if (preg_match(self::TERM, $address, $match) !== 1) {
            return null;
        }
        $term = urldecode($match[1]);
        if (!mb_check_encoding($term, 'UTF-8')) {
            // Older search engines use ISO-8859-1
            $term = mb_convert_encoding($term, 'UTF-8', 'ISO-8859-1');
        }
        $term = trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(html_entity_decode($term))));

        return $term === '' ? null : $term;
    }
}
