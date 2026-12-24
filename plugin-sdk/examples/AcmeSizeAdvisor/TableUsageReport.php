<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Report\Report;
use Nuevo5\AdminApi\Report\ReportColumn;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportResult;

final class TableUsageReport implements Report
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'acme-size-advisor-usage';
    }

    public function rights(): array
    {
        return [['acme_size_advisor', 'read']];
    }

    public function info(string $language): ReportInfo
    {
        return $language === 'de'
            ? new ReportInfo('Größentabellen', 'Neue Zuordnungen je Tabelle', 'acme-size-advisor', groupLabel: 'Größenberater', shops: false)
            : new ReportInfo('Size tables', 'New assignments per table', 'acme-size-advisor', groupLabel: 'Size advisor', shops: false);
    }

    public function load(ReportQuery $query): ReportResult
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT t.name, COUNT(*) AS number FROM acme_size_table_article a JOIN acme_size_table t ON t.id = a.table_id
             WHERE a.created_at >= :from AND a.created_at < :until GROUP BY t.id, t.name ORDER BY number DESC, t.name',
            ['from' => $query->from->format('Y-m-d'), 'until' => $query->until->format('Y-m-d')]
        );
        $german = $query->language === 'de';

        return ReportResult::all(
            [new ReportColumn('name', 'text', $german ? 'Tabelle' : 'Table'), new ReportColumn('number', 'integer', $german ? 'Artikel' : 'Articles')],
            array_map(static fn (array $row): array => ['name' => (string) $row['name'], 'number' => (int) $row['number']], $rows)
        );
    }
}
