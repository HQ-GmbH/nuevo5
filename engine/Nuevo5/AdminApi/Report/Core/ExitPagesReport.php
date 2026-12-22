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
 * Last page visitors opened before they left their cart. Shown on the page of cancelled orders, not in the catalogue.
 */
final class ExitPagesReport extends BasketReport
{
    /**
     * Controllers of the storefront with a name for people ("exit.<name>" in {@see ReportTexts})
     */
    private const PAGES = [
        'account', 'address', 'ajaxsearch', 'blog', 'campaign', 'checkout', 'compare', 'custom', 'detail', 'error', 'forms',
        'index', 'listing', 'newsletter', 'note', 'payment', 'register', 'search', 'sitemap', 'tellafriend',
    ];

    public function name(): string
    {
        return 'exit-pages';
    }

    public function info(string $language): ReportInfo
    {
        return new ReportInfo(
            self::text($language, 'exit-pages'),
            self::text($language, 'exit-pages.hint'),
            'visitors',
            shops: false,
            listed: false,
            note: self::text($language, 'exit-pages.note'),
            searchable: true,
        );
    }

    public function load(ReportQuery $query): ReportResult
    {
        // The shop writes the page to all positions of the cart; only one that was just added is still empty
        $baskets = $this->baskets($query)->select('basket.sessionID', 'MAX(basket.lastviewport) AS viewport')->groupBy('basket.sessionID');
        $builder = $this->source->builder()
            ->select('LOWER(sessions.viewport) AS page', 'COUNT(*) AS baskets')
            ->from('(' . $baskets->getSQL() . ')', 'sessions')
            ->groupBy('LOWER(sessions.viewport)')
            ->setParameters($baskets->getParameters(), $baskets->getParameterTypes());
        $data = $this->source->rows('Nuevo5_CancelledOrders_ExitPages', $builder);

        $extra = AnalyticsSource::extraColumns($data[0] ?? [], ['page', 'baskets']);
        $all = (int) self::sum($data, 'baskets');
        $rows = [];
        foreach ($data as $source) {
            $page = trim((string) $source['page']);
            $name = \in_array($page, self::PAGES, true) ? self::text($query->language, 'exit.' . $page) : self::named($page, $query->language, 'exit.unknown');
            if (self::matches($query, [$name, $page])) {
                $number = self::int($source['baskets']);
                $rows[] = ['name' => $name, 'baskets' => $number, 'share' => self::percent($number, $all), 'page' => $page] + AnalyticsSource::extraValues($source, $extra);
            }
        }
        $rows = self::largestFirst($rows, 'baskets');
        $baskets = self::column($query, 'baskets', 'integer', 'baskets');

        return ReportResult::all(
            [
                self::column($query, 'name', 'text', 'exitPage'),
                $baskets,
                self::column($query, 'share', 'percent', 'share'),
                self::column($query, 'page', 'text', 'exitController'),
                ...$extra,
            ],
            $rows,
            ['baskets' => (int) self::sum($rows, 'baskets')],
            new ReportChart(ReportChart::SHARES, 'name', [['label' => $baskets->label, 'columns' => ['baskets']]])
        );
    }
}
