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

namespace HQGmbHEnterpriseSearch\AdminApi\Report;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\AdminApi\AclResource;
use Nuevo5\AdminApi\Report\Report;
use Nuevo5\AdminApi\Report\ReportChart;
use Nuevo5\AdminApi\Report\ReportColumn;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

/**
 * Report "Suche ohne Treffer" in the area "Auswertungen" (docs/backend/reports.md): what visitors searched for without
 * finding anything, for each shop. The statistic has one row for each term and shop with the number of all searches so far
 * and the time of the last one. The period therefore chooses the terms by their last search.
 */
final class EmptySearchesReport implements Report
{
    public const NAME = 'hq-empty-searches';

    private const TEXTS = [
        'de' => [
            'label' => 'Suche ohne Treffer',
            'hint' => 'Wonach Besucher gesucht und nichts gefunden haben',
            'note' => 'Liefert HQ Enterprise Suche. Gezeigt werden Begriffe, die im Zeitraum zuletzt gesucht wurden; die Anzahl umfasst alle Suchen seit Beginn der Aufzeichnung. Synonyme helfen bei diesen Begriffen.',
            'term' => 'Suchbegriff',
            'shop' => 'Shop',
            'searches' => 'Suchen insgesamt',
            'searches.help' => 'Alle Suchen seit Beginn der Aufzeichnung, nicht nur im Zeitraum.',
            'last' => 'Zuletzt gesucht',
            'deleted' => 'Gelöschter Shop',
        ],
        'en' => [
            'label' => 'Searches without results',
            'hint' => 'What visitors searched for without finding anything',
            'note' => 'Provided by HQ Enterprise Search. The report has the terms last searched for in the period; the number includes all searches since the recording started. Synonyms help with these terms.',
            'term' => 'Search term',
            'shop' => 'Shop',
            'searches' => 'Searches in total',
            'searches.help' => 'All searches since the recording started, not only those of the period.',
            'last' => 'Last searched for',
            'deleted' => 'Deleted shop',
        ],
    ];

    /**
     * Column of the report => column of the query
     */
    private const SORTABLE = ['term' => 'statistic.searchTerm', 'shop' => 'shops.name', 'searches' => 'statistic.searchesCount', 'last' => 'statistic.lastSearchDate'];

    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function rights(): array
    {
        return [['analytics', 'read'], [AclResource::NAME, AclResource::READ]];
    }

    public function info(string $language): ReportInfo
    {
        $texts = self::TEXTS[$language === 'de' ? 'de' : 'en'];

        return new ReportInfo($texts['label'], $texts['hint'], 'visitors', note: $texts['note'], logged: true);
    }

    public function load(ReportQuery $query): ReportResult
    {
        $texts = self::TEXTS[$query->language === 'de' ? 'de' : 'en'];
        $builder = $this->connection->createQueryBuilder()
            ->from('s_plugin_hq_enterprise_search_statistics', 'statistic')
            ->where('statistic.resultsCount = 0')
            ->andWhere('statistic.lastSearchDate >= :from')
            ->andWhere('statistic.lastSearchDate < :until')
            ->setParameter('from', $query->from->format('Y-m-d'))
            ->setParameter('until', $query->until->format('Y-m-d'));
        if ($query->shops !== []) {
            $builder->andWhere('statistic.shopId IN (:shops)')->setParameter('shops', array_keys($query->shops), ArrayParameterType::INTEGER);
        }
        $sums = (clone $builder)->select('COUNT(*) AS total', 'SUM(statistic.searchesCount) AS searches')->executeQuery()->fetchAssociative();

        $builder->select('statistic.searchTerm AS term', 'shops.name AS shop', 'statistic.searchesCount AS searches', 'DATE(statistic.lastSearchDate) AS last')
            ->leftJoin('statistic', 's_core_shops', 'shops', 'shops.id = statistic.shopId')
            ->setFirstResult($query->offset)
            ->setMaxResults($query->limit);
        $column = $query->sort !== null ? self::SORTABLE[$query->sort] ?? null : null;
        if ($column !== null) {
            $builder->addOrderBy($column, $query->descending ? 'DESC' : 'ASC');
        }
        $builder->addOrderBy('statistic.searchesCount', 'DESC')->addOrderBy('statistic.searchTerm')->addOrderBy('statistic.id');

        $rows = [];
        foreach ($builder->executeQuery()->fetchAllAssociative() as $row) {
            $rows[] = [
                'term' => (string) $row['term'],
                'shop' => (string) ($row['shop'] ?? $texts['deleted']),
                'searches' => (int) $row['searches'],
                'last' => (string) $row['last'],
            ];
        }
        $largestFirst = $query->sort === null || ($query->sort === 'searches' && $query->descending);

        return ReportResult::page(
            [
                new ReportColumn('term', 'text', $texts['term']),
                new ReportColumn('shop', 'text', $texts['shop']),
                new ReportColumn('searches', 'integer', $texts['searches'], $texts['searches.help']),
                new ReportColumn('last', 'day', $texts['last']),
            ],
            $rows,
            (int) ($sums['total'] ?? 0),
            ['searches' => (int) ($sums['searches'] ?? 0)],
            $query->offset === 0 && $largestFirst
                ? new ReportChart(ReportChart::SHARES, 'term', [['label' => $texts['searches'], 'columns' => ['searches']]])
                : null
        );
    }
}
