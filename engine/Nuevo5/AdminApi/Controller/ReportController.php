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

namespace Nuevo5\AdminApi\Controller;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\ImportExport\TableException;
use Nuevo5\AdminApi\ImportExport\TableWriter;
use Nuevo5\AdminApi\ListExport\ListExportLog;
use Nuevo5\AdminApi\Report\Core\ReportTexts;
use Nuevo5\AdminApi\Report\Report;
use Nuevo5\AdminApi\Report\ReportColumn;
use Nuevo5\AdminApi\Report\ReportDrill;
use Nuevo5\AdminApi\Report\ReportInfo;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportRegistry;
use Nuevo5\AdminApi\Report\ReportResult;
use Nuevo5\AdminApi\Report\ReportRunner;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Throwable;

/**
 * Reports (docs/backend/reports.md): the catalogue, the figures of one report with chart and table, and its export. Takes
 * over the classic modules "analytics" and "overview".
 *
 * The rights belong to the report, so the routes require a signed-in user and the controller checks the right of the
 * report before it reads anything.
 *
 * @phpstan-type Entry array{name: string, plugin: string|null, label: string, hint: string, note: string|null, group: string, shops: bool, amounts: bool, maxDays: int, listed: bool, searchable: bool}
 */
final class ReportController
{
    private const NAME = ['name' => '[a-z][a-z0-9-]{0,63}'];

    /**
     * Groups of nuevo5 in their order; those of plugins follow
     */
    private const GROUPS = ['overview', 'turnover', 'customers', 'products', 'visitors'];

    /**
     * Days shown without a choice, today included. Short, so that the first look is fast on large tables as well.
     */
    private const DEFAULT_DAYS = 30;

    private const MAX_SHOPS = 20;

    private const MAX_ROWS = 100;

    public function __construct(
        private readonly ReportRegistry $registry,
        private readonly ReportRunner $runner,
        private readonly Connection $connection,
        private readonly ListExportLog $exportLog,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Reports the user may see, by group.
     *
     * @return array{groups: list<array{name: string, label: string, reports: list<Entry>}>}
     */
    #[AdminRoute(path: '/reports', methods: ['GET'], name: 'reports.list', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $language = DashboardController::language($context);
        $found = [];
        foreach ($this->registry->reports() as $name => $report) {
            if (!RegisteredRights::isAllowed($context, $report->rights())) {
                continue;
            }
            try {
                $info = $report->info($language);
            } catch (Throwable $exception) {
                $this->logger->error('Reports: "' . $name . '" is left out.', ['exception' => $exception]);
                continue;
            }
            if ($info->listed) {
                $found[] = [$info, self::entry($report, $info)];
            }
        }
        usort($found, static fn (array $a, array $b): int => $a[0]->position <=> $b[0]->position);

        $groups = [];
        foreach (self::GROUPS as $group) {
            $groups[$group] = ['name' => $group, 'label' => ReportTexts::get($language, 'group.' . $group), 'reports' => []];
        }
        foreach ($found as [$info, $entry]) {
            $groups[$info->group] ??= ['name' => $info->group, 'label' => $info->groupLabel ?? $info->group, 'reports' => []];
            $groups[$info->group]['reports'][] = $entry;
        }

        return ['groups' => array_values(array_filter($groups, static fn (array $group): bool => $group['reports'] !== []))];
    }

    /**
     * Figures of a report.
     *
     * @return array{report: Entry, from: string, to: string, shops: list<int>, amount: string|null, currency: string, columns: list<array{name: string, type: string, label: string, help: string|null, shopId: int|null, sortable: bool, article: string|null}>, rows: list<object>, totals: object, sort: string|null, chart: array<string, mixed>|null, drills: list<array{report: string, label: string, key: string, when: string|null}>, path: list<array{parent: string, label: string}>, page: int, limit: int, total: int}
     */
    #[AdminRoute(path: '/reports/{name}', methods: ['GET'], name: 'reports.read', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::NAME, query: ['from', 'to', 'shops', 'amount', 'parent', 'q', 'sort', 'page', 'limit', 'chart'])]
    public function read(Request $request, AdminApiContext $context): array
    {
        $report = $this->report($request, $context);
        $language = DashboardController::language($context);
        $info = $report->info($language);
        $page = QueryValue::int($request, 'page', 1, 1, 100000);
        $limit = QueryValue::int($request, 'limit', 25, 1, self::MAX_ROWS);
        $query = $this->query($request, $info, $language, ($page - 1) * $limit, $limit);
        $result = $this->runner->load($report, $query);

        return [
            'report' => self::entry($report, $info),
            'from' => $query->from->format('Y-m-d'),
            'to' => $query->until->modify('-1 day')->format('Y-m-d'),
            'shops' => array_keys($query->shops),
            'amount' => $info->amounts ? ($query->net ? 'net' : 'gross') : null,
            'currency' => $this->currency(),
            'columns' => array_map(static fn (ReportColumn $column): array => $column->toArray(), $result->columns),
            'rows' => array_map(static fn (array $row): object => (object) $row, ReportRunner::rows($result, $query)),
            'totals' => (object) $result->totals,
            'sort' => ReportRunner::sort($result, $query),
            'chart' => QueryValue::flag($request, 'chart') === false ? null : ReportRunner::chart($result),
            'drills' => array_map(static fn (ReportDrill $drill): array => ['report' => $drill->report, 'label' => $drill->label, 'key' => $drill->key, 'when' => $drill->when], $result->drills),
            'path' => $result->path,
            'page' => $page,
            'limit' => $limit,
            'total' => $result->total ?? \count($result->rows),
        ];
    }

    /**
     * All rows of a report as a file. Exports of what visitors have typed in are logged, like those of customer data.
     */
    #[AdminRoute(path: '/reports/{name}/export', methods: ['GET'], name: 'reports.export', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::NAME, query: ['from', 'to', 'shops', 'amount', 'parent', 'q', 'sort', 'format'])]
    public function export(Request $request, AdminApiContext $context): BinaryFileResponse
    {
        $report = $this->report($request, $context);
        $language = DashboardController::language($context);
        $format = QueryValue::text($request, 'format', 10) ?? 'csv';
        if (!\in_array($format, ['csv', 'xlsx'], true)) {
            throw ProblemException::badRequest('"format" must be csv or xlsx.');
        }
        $info = $report->info($language);
        $query = $this->query($request, $info, $language, 0, ReportRunner::MAX_EXPORT_ROWS);
        $result = $this->runner->load($report, $query);
        $total = $result->total ?? \count($result->rows);
        // Never a file that silently lacks rows
        if ($total > ReportRunner::MAX_EXPORT_ROWS) {
            throw new ProblemException(422, 'Unprocessable Entity', sprintf('The report has %d rows, at most %d can be exported.', $total, ReportRunner::MAX_EXPORT_ROWS), 'about:blank', [], null, ['code' => 'too_many_rows', 'max' => ReportRunner::MAX_EXPORT_ROWS]);
        }
        $response = self::file($result, $query, $info, $format, $this->currency());
        $period = $query->from->format('Y-m-d') . '_' . $query->until->modify('-1 day')->format('Y-m-d');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $report->name() . '_' . $period . '.' . $format);
        if ($info->logged) {
            $this->exportLog->write('downloaded', [
                'id' => 0,
                'list_path' => 'reports/' . $report->name(),
                'format' => $format,
                'total' => $total,
                'fields' => json_encode(array_map(static fn (ReportColumn $column): array => ['name' => $column->name], $result->columns), \JSON_THROW_ON_ERROR),
                'list_query' => http_build_query(['from' => 1, 'to' => 1, 'shops' => $query->shops !== [] ? 1 : '', 'parent' => $query->parent !== null ? 1 : '', 'q' => $query->search !== null ? 1 : '']),
            ], $context, $request);
        }

        return $response;
    }

    private static function file(ReportResult $result, ReportQuery $query, ReportInfo $info, string $format, string $currency): BinaryFileResponse
    {
        $table = ReportRunner::table($result, $query, $currency);
        $german = $query->language === 'de';
        $path = tempnam(sys_get_temp_dir(), 'nuevo5-report-');
        if ($path === false) {
            throw new ProblemException(500, 'Internal Server Error', 'The file cannot be written.');
        }
        try {
            // The separators spreadsheets expect in the language of the user
            TableWriter::write($path, $format, $table['header'], $table['rows'], $german ? ';' : ',', 'UTF-8', $german ? ',' : '.', mb_substr($info->label, 0, 31));
        } catch (TableException $exception) {
            @unlink($path);
            throw new ProblemException(500, 'Internal Server Error', $exception->getMessage());
        }
        $type = $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=utf-8';
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => $type], false);
        $response->deleteFileAfterSend(true);

        return $response;
    }

    private function report(Request $request, AdminApiContext $context): Report
    {
        $report = $this->registry->reports()[(string) $request->attributes->get('name')] ?? throw ProblemException::notFound('Unknown report.');
        RegisteredRights::assert($context, $report->rights());

        return $report;
    }

    private function query(Request $request, ReportInfo $info, string $language, int $offset, int $limit): ReportQuery
    {
        $to = self::date(QueryValue::text($request, 'to', 10), 'to') ?? new DateTimeImmutable('today');
        $from = self::date(QueryValue::text($request, 'from', 10), 'from') ?? $to->modify('-' . (self::DEFAULT_DAYS - 1) . ' days');
        if ($from > $to) {
            throw ProblemException::badRequest('"from" must not be after "to".');
        }
        $until = $to->modify('+1 day');
        if ((int) $from->diff($until)->days > $info->maxDays) {
            throw new ProblemException(422, 'Unprocessable Entity', sprintf('The period can have at most %d days.', $info->maxDays), 'about:blank', [], null, ['code' => 'period_too_long', 'max' => $info->maxDays]);
        }
        $amount = QueryValue::text($request, 'amount', 10) ?? 'gross';
        if (!\in_array($amount, ['gross', 'net'], true)) {
            throw ProblemException::badRequest('"amount" must be gross or net.');
        }
        $sort = QueryValue::text($request, 'sort', 101);
        $shopIds = QueryValue::ids($request, 'shops', self::MAX_SHOPS) ?? [];

        return new ReportQuery(
            $from,
            $until,
            $info->shops ? $this->shops($shopIds) : [],
            $info->amounts && $amount === 'net',
            QueryValue::text($request, 'parent', 255),
            $language,
            $sort !== null ? ltrim($sort, '-') : null,
            $sort !== null && str_starts_with($sort, '-'),
            $offset,
            $limit,
            $info->searchable ? QueryValue::text($request, 'q', 100) : null
        );
    }

    private static function date(?string $value, string $name): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value || $date->format('Y') < '1000') {
            throw ProblemException::badRequest(sprintf('"%s" must be a date like 2026-12-21.', $name));
        }

        return $date;
    }

    /**
     * Names of the chosen shops in the order of the shops.
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    private function shops(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $shops = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT id, name FROM s_core_shops ORDER BY `default` DESC, position, id') as $id => $name) {
            if (\in_array((int) $id, $ids, true)) {
                $shops[(int) $id] = (string) $name;
            }
        }
        if (\count($shops) !== \count($ids)) {
            throw ProblemException::badRequest('"shops[]" has an unknown shop.');
        }

        return $shops;
    }

    /**
     * Code of the default currency, e.g. "EUR".
     */
    private function currency(): string
    {
        return (string) $this->connection->fetchOne('SELECT currency FROM s_core_currencies ORDER BY standard DESC, position, id LIMIT 1');
    }

    /**
     * @return Entry
     */
    private static function entry(Report $report, ReportInfo $info): array
    {
        return [
            'name' => $report->name(),
            'plugin' => ReportRegistry::plugin($report),
            'label' => $info->label,
            'hint' => $info->hint,
            'note' => $info->note,
            'group' => $info->group,
            'shops' => $info->shops,
            'amounts' => $info->amounts,
            'maxDays' => $info->maxDays,
            'listed' => $info->listed,
            'searchable' => $info->searchable,
        ];
    }
}
