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

namespace Shopware\Tests\Unit\AdminApi;

use DateTimeImmutable;
use InvalidArgumentException;
use Nuevo5\AdminApi\Dashboard\QueryTimeLimit;
use Nuevo5\AdminApi\Dashboard\QueryTooSlowException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Report\AnalyticsSource;
use Nuevo5\AdminApi\Report\Core\AmountReport;
use Nuevo5\AdminApi\Report\Core\ReferrerHosts;
use Nuevo5\AdminApi\Report\Core\ReferrerSearchTermsReport;
use Nuevo5\AdminApi\Report\Core\ReportTexts;
use Nuevo5\AdminApi\Report\Report;
use Nuevo5\AdminApi\Report\ReportChart;
use Nuevo5\AdminApi\Report\ReportColumn;
use Nuevo5\AdminApi\Report\ReportQuery;
use Nuevo5\AdminApi\Report\ReportRegistry;
use Nuevo5\AdminApi\Report\ReportResult;
use Nuevo5\AdminApi\Report\ReportRunner;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ReportTest extends TestCase
{
    public function testRegistryLeavesOutFaultyReportsAndKeepsThoseOfNuevo5(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        // Capital letter, no right, name used twice, name of nuevo5
        $logger->expects(static::exactly(4))->method('error');
        $own = new AmountReport(static::createStub(AnalyticsSource::class), 'month');
        $registry = new ReportRegistry([
            self::report('month', [['order', 'read']]),
            self::report('acme-returns', [['order', 'read']]),
            self::report('Acme', [['order', 'read']]),
            self::report('acme-open', []),
            self::report('acme-returns', [['order', 'read']]),
            $own,
            self::report('month', [['order', 'read']]),
        ], $logger);

        static::assertSame(['month', 'acme-returns'], array_keys($registry->reports()));
        static::assertSame($own, $registry->reports()['month']);
        static::assertNull(ReportRegistry::plugin($own));
    }

    public function testUnknownKindsAndTypesAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ReportColumn('x', 'date', 'X');
    }

    public function testStepsOfThePeriod(): void
    {
        // Thursday to Sunday of the next week, over the end of the year
        $query = self::query('2026-12-31', '2027-01-11');

        static::assertCount(11, $query->days());
        static::assertSame(['2026-12', '2027-01'], $query->months());
        static::assertSame(['2026-12-28', '2027-01-04'], $query->weeks());
        // The change to summer time neither adds nor loses a day
        static::assertCount(31, self::query('2026-03-01', '2026-04-01')->days());
        static::assertSame([], self::query('2026-01-01', '2026-01-02', shops: [1 => 'A'])->comparedShops());
    }

    public function testReportThatTakesTooLongIsExplained(): void
    {
        $limit = $this->createMock(QueryTimeLimit::class);
        $limit->expects(static::once())->method('run')->with(ReportRunner::MILLISECONDS)->willThrowException(new QueryTooSlowException('slow'));
        try {
            (new ReportRunner($limit))->load(self::report('month', [['order', 'read']]), self::query('2026-01-01', '2026-01-02'));
            static::fail('The report must be stopped.');
        } catch (ProblemException $exception) {
            static::assertSame([503, 'too_slow'], [$exception->getStatus(), $exception->getExtensions()['code'] ?? null]);
        }
    }

    public function testRowsAreSortedAndCut(): void
    {
        $result = ReportResult::all(
            [new ReportColumn('name', 'text', 'Name'), new ReportColumn('value', 'money', 'Wert')],
            [['name' => 'b10', 'value' => 1.0], ['name' => 'b9', 'value' => null], ['name' => 'A', 'value' => 3.0]]
        );
        $names = static fn (?string $sort, bool $descending = false, int $offset = 0): array => array_column(ReportRunner::rows($result, self::query('2026-01-01', '2026-01-02', $sort, $descending, $offset, 2)), 'name');

        static::assertSame(['b10', 'b9'], $names(null));
        static::assertSame(['A', 'b9'], $names('name'));
        static::assertSame(['b10'], $names('name', false, 2));
        static::assertSame(['A', 'b10'], $names('value', true));
        static::assertSame(['b10', 'A'], $names('value'), 'Rows without a value come last');
    }

    public function testSharesHaveTheLargestRowsAndTheRest(): void
    {
        $columns = [new ReportColumn('name', 'text', 'Name'), new ReportColumn('value', 'integer', 'Wert')];
        $rows = array_map(static fn (int $value): array => ['name' => 'n' . $value, 'value' => $value], range(0, 12));
        $chart = new ReportChart(ReportChart::SHARES, 'name', [['label' => 'Wert', 'columns' => ['value']], ['label' => 'Weg', 'columns' => ['missing']]]);

        $measures = ReportRunner::chart(ReportResult::all($columns, $rows, [], $chart))['measures'] ?? [];
        static::assertCount(1, $measures);
        static::assertCount(11, $measures[0]['shares']);
        static::assertSame('n12', $measures[0]['shares'][0]['label']);
        static::assertSame(['label' => null, 'value' => 3.0], $measures[0]['shares'][10]);

        $page = ReportRunner::chart(ReportResult::page($columns, \array_slice($rows, 10), 13, ['value' => 78], $chart));
        static::assertSame(['label' => null, 'value' => 45.0], $page['measures'][0]['shares'][3] ?? null);
    }

    public function testExportNamesDays(): void
    {
        static::assertSame('Sonntag', ReportRunner::cell(7, 'weekday', 'de'));
        static::assertSame('09:00', ReportRunner::cell(9, 'hour', 'de'));
        // The week belongs to the year of its Thursday
        static::assertSame('2026-W53', ReportRunner::cell('2026-12-28', 'week', 'en'));
        static::assertNull(ReportRunner::cell(null, 'money', 'de'));
    }

    public function testNamesOfWebsites(): void
    {
        static::assertSame('example.org', ReferrerHosts::name('www.example.org:443'));
        static::assertSame('example.org', ReferrerHosts::name('user:pass@example.org'));
        static::assertSame('example.org', ReferrerHosts::name('example.org?x=1'));
        static::assertNull(ReferrerHosts::name(''));
    }

    public function testSearchTermsOfAddresses(): void
    {
        static::assertSame('rote schuhe', ReferrerSearchTermsReport::term('https://example.org/?a=1&q=Rote++Schuhe'));
        static::assertSame('müller', ReferrerSearchTermsReport::term('https://example.org/?q=M%C3%BCller'));
        static::assertSame('müller', ReferrerSearchTermsReport::term('https://example.org/?q=m%FCller'));
        static::assertNull(ReferrerSearchTermsReport::term('https://example.org/?page=2'));
        static::assertNull(ReferrerSearchTermsReport::term('https://example.org/?q=&x=1'));
    }

    public function testTextsAreCompleteInBothLanguages(): void
    {
        $texts = ReportTexts::all();

        static::assertSame(array_keys($texts['de']), array_keys($texts['en']));
        static::assertNotContains('', array_merge(...array_values($texts)));
        static::assertSame('Umsatz', ReportTexts::get('de', 'turnover'));
        static::assertNull(ReportTexts::find('de', 'day.help'));
    }

    /**
     * @param array<int, string> $shops
     */
    private static function query(string $from, string $until, ?string $sort = null, bool $descending = false, int $offset = 0, int $limit = 50, array $shops = []): ReportQuery
    {
        return new ReportQuery(new DateTimeImmutable($from), new DateTimeImmutable($until), $shops, false, null, 'de', $sort, $descending, $offset, $limit);
    }

    /**
     * @param list<array{0: string, 1: string}> $rights
     */
    private static function report(string $name, array $rights): Report
    {
        $report = static::createStub(Report::class);
        $report->method('name')->willReturn($name);
        $report->method('rights')->willReturn($rights);

        return $report;
    }
}
