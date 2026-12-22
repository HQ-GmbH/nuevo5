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

namespace Shopware\Tests\Functional\AdminApi;

use ArrayObject;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use HQGmbHEnterpriseSearch\AdminApi\Report\EmptySearchesReport;
use Nuevo5\AdminApi\ListExport\ListExportLog;
use Nuevo5\AdminApi\Report\ReportQuery;
use PHPUnit\Framework\TestCase;
use Shopware\Models\Analytics\Repository;
use Shopware\Tests\Functional\Components\Withdrawal\WithdrawalFixtureTrait;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch\PluginAutoloader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Reports: rights, figures of orders created here, the filter events for plugins, paging and export. The figures are read
 * for days in March 2001, for which there is no other data. 5 March 2001 was a Monday.
 */
class ReportApiTest extends TestCase
{
    use AdminApiBehaviour;
    use WithdrawalFixtureTrait;

    private const PERIOD = 'from=2001-03-05&to=2001-03-11';

    private const DAY = '2001-03-06';

    /**
     * Events of the classic module by the report that uses them
     */
    private const EVENTS = [
        'daily' => ['ShopStatisticTurnover', 'DailyVisitors', 'DailyRegistrations'],
        'conversion' => ['DailyShopVisitors', 'DailyShopOrders'],
        'month' => ['AmountPerMonth'],
        'week' => ['AmountPerWeek'],
        'weekday' => ['AmountPerWeekday'],
        'hour' => ['AmountPerHour'],
        'countries' => ['AmountPerCountry'],
        'payment-methods' => ['AmountPerPayment'],
        'shipping-methods' => ['AmountPerShipping'],
        'devices' => ['ProductAmountPerDevice'],
        'customer-groups' => ['CustomerGroupAmount'],
        'referrer-turnover' => ['ReferrerRevenue'],
        'partners' => ['PartnerRevenue'],
        'new-customers' => ['OrdersOfCustomers'],
        'customer-age' => ['AgeOfCustomers'],
        'products-sold' => ['ProductSales'],
        'categories' => ['ProductAmountPerCategory'],
        'manufacturers' => ['ProductAmountPerManufacturer'],
        'product-views' => ['ProductImpressions'],
        'visitors' => ['VisitorImpressions'],
        'referrers' => ['VisitedReferrer'],
        'search-terms' => ['SearchTerms'],
        'referrer-urls' => ['ReferrerUrls'],
        'referrer-search-terms' => ['ReferrerSearchTerms'],
    ];

    private Connection $connection;

    /**
     * @var list<Enlight_Event_Handler_Default>
     */
    private array $listeners = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->listeners as $listener) {
            $this->getContainer()->get('events')->removeListener($listener);
        }
        parent::tearDown();
    }

    public function testRoutesNeedASession(): void
    {
        $this->assertRoutesNeedPrivileges('reports', ['name' => 'month']);
    }

    public function testOverviewAndAnalyticsAreSeparateRights(): void
    {
        $this->signInWithPrivileges(['overview' => ['read']]);
        static::assertSame(['daily'], $this->names());
        $this->report('daily');
        $this->requestJson(403, 'GET', '/v1/reports/month?' . self::PERIOD);
        $this->requestJson(403, 'GET', '/v1/reports/search-terms/export?' . self::PERIOD);

        $this->signInWithPrivileges(['analytics' => ['read']]);
        static::assertCount(22, array_diff($this->names(), ['hq-empty-searches']));
        $this->report('daily');
        $this->report('month');
        $this->requestJson(404, 'GET', '/v1/reports/unknown');

        $this->signInWithPrivileges(['order' => ['read']]);
        static::assertSame([], $this->names());
        $this->requestJson(403, 'GET', '/v1/reports/daily');
    }

    public function testEveryReportUsesItsEvents(): void
    {
        $this->signIn();
        /** @var ArrayObject<int, string> $called */
        $called = new ArrayObject();
        foreach (array_merge(...array_values(self::EVENTS)) as $event) {
            $this->listen($event, static function (QueryBuilder $builder, mixed $subject) use ($called, $event): QueryBuilder {
                static::assertInstanceOf(Repository::class, $subject);
                $called->append($event);

                return $builder;
            });
        }
        // Also the default period with the demo data, two compared shops and net amounts
        foreach (self::EVENTS as $report => $events) {
            $parent = str_starts_with($report, 'referrer-') && $report !== 'referrer-turnover' ? '&parent=example.org' : '';
            foreach ([self::PERIOD, 'from=2010-01-01&to=2011-12-31', self::PERIOD . '&amount=net&shops[]=1&shops[]=' . $this->secondShop()] as $query) {
                $called->exchangeArray([]);
                $this->requestJson(200, 'GET', '/v1/reports/' . $report . '?' . $query . $parent);
                static::assertSame($events, $called->getArrayCopy(), $report);
            }
        }
    }

    public function testAmountsUseCurrencyFactorTaxAndStatus(): void
    {
        $this->signIn();
        $this->order(['invoice_amount' => 238.0, 'invoice_amount_net' => 200.0, 'currencyFactor' => 2.0]);
        $this->order(['invoice_amount' => 100.0, 'invoice_amount_net' => 90.0, 'currencyFactor' => 0]);
        $this->order(['invoice_amount' => 999.0, 'status' => 4]);
        $this->order(['invoice_amount' => 999.0, 'status' => -1]);

        foreach (['month', 'week', 'weekday', 'hour', 'countries', 'payment-methods', 'shipping-methods', 'devices', 'customer-groups'] as $name) {
            $gross = $this->report($name);
            static::assertEquals(['orderCount' => 2, 'turnover' => 219, 'average' => 109.5], $gross['totals'], $name);
            static::assertEquals(190, $this->report($name, '&amount=net')['totals']['turnover'], $name);
        }
        $daily = $this->report('daily', '&limit=100');
        static::assertEquals([219, 109.5], [$daily['totals']['turnover'], $daily['totals']['average']]);
        static::assertNull($daily['rows'][0]['average'], 'No order, no average');
        static::assertCount(7, $daily['rows'], 'Days without orders have a row');
        static::assertSame('2001-03-11', $daily['rows'][0]['date'], 'The latest day comes first');
        static::assertSame('2001-03-05', $daily['chart']['categories'][0], 'The chart starts with the first day');
        static::assertEquals(219, $daily['chart']['measures'][0]['series'][0]['values'][1]);
        static::assertSame([2, 1], [$this->report('weekday')['rows'][1]['orderCount'], \count($this->report('week')['rows'])]);
        static::assertSame('2001-03-05', $this->report('week')['rows'][0]['name']);

        $conversion = $this->report('conversion')['totals'];
        static::assertSame([2, 1], [$conversion['orderCount'], $conversion['cancelledOrders']]);
        static::assertEqualsWithDelta(66.67, $conversion['basketConversion'], 0.001);
    }

    public function testLinesOfNetOrdersAreConvertedToo(): void
    {
        $this->signIn();
        $article = $this->articleId();
        $gross = $this->order(['net' => 0, 'taxfree' => 0, 'currencyFactor' => 1]);
        $net = $this->order(['net' => 1, 'taxfree' => 0, 'currencyFactor' => 1]);
        $this->positions($gross, ['articleID' => $article, 'price' => 119, 'tax_rate' => 19, 'quantity' => 2]);
        $this->positions($net, ['articleID' => $article, 'price' => 100, 'tax_rate' => 19, 'quantity' => 1]);

        foreach (['products-sold' => 'turnover', 'manufacturers' => 'turnover'] as $name => $column) {
            // Two positions for each order
            static::assertEquals(2 * 357, $this->report($name)['totals'][$column], $name);
            static::assertEquals(2 * 300, $this->report($name, '&amount=net')['totals'][$column], $name);
        }
        $sold = $this->report('products-sold');
        static::assertSame([6, $article], [$sold['rows'][0]['sales'], $sold['rows'][0]['articleId']]);
        static::assertSame(1, $sold['total']);
        static::assertEquals([['label' => $sold['rows'][0]['name'], 'value' => 6]], $sold['chart']['measures'][0]['shares']);
    }

    public function testShopsLimitAndCompare(): void
    {
        $this->signIn();
        $second = $this->secondShop();
        $this->order(['invoice_amount' => 10, 'currencyFactor' => 1, 'language' => 1]);
        $this->order(['invoice_amount' => 30, 'currencyFactor' => 1, 'language' => $second]);
        $this->order(['invoice_amount' => 500, 'currencyFactor' => 1, 'language' => 999]);
        foreach ([1 => 4, $second => 6] as $shop => $visits) {
            $this->connection->insert('s_statistics_visitors', ['shopID' => $shop, 'datum' => self::DAY, 'pageimpressions' => 9, 'uniquevisits' => $visits, 'deviceType' => 'mobile']);
        }

        static::assertEquals(540, $this->report('daily')['totals']['turnover']);
        $one = $this->report('daily', '&shops[]=1');
        static::assertEquals([10, 4, 4], [$one['totals']['turnover'], $one['totals']['visits'], $one['totals']['visitsPerOrder']]);
        $both = $this->report('month', '&shops[]=1&shops[]=' . $second);
        static::assertEquals([40, 10, 30], [$both['totals']['turnover'], $both['rows'][0]['turnover1'], $both['rows'][0]['turnover' . $second]]);
        static::assertSame(['turnover1', 'turnover' . $second], array_column($both['chart']['measures'][0]['series'], 'name'));
        static::assertSame([null, null, null, null, 1, $second, 1, $second], array_column($both['columns'], 'shopId'));
        static::assertSame(10, $this->report('visitors', '&shops[]=1&shops[]=' . $second)['totals']['mobileVisits']);
        $this->requestJson(400, 'GET', '/v1/reports/month?shops[]=99999');

        $this->order(['language' => $second, 'status' => -1]);
        $rates = array_column($this->report('conversion', '&shops[]=1&shops[]=' . $second)['rows'], null, 'date')[self::DAY];
        static::assertEquals([25, 100, 0], [$rates['orderConversion1'], $rates['basketConversion1'], $rates['basketVisitConversion1']]);
        static::assertEquals([16.67, 50, 16.67], [$rates['orderConversion' . $second], $rates['basketConversion' . $second], $rates['basketVisitConversion' . $second]]);
    }

    public function testNewCustomersCountOnce(): void
    {
        $this->signIn();
        $this->connection->update('s_user', ['firstlogin' => self::DAY, 'birthday' => '1980-05-01', 'language' => '1'], ['id' => 1]);
        $this->order([]);
        $this->order([]);
        $this->order(['ordertime' => '2001-03-08 10:00:00']);

        $daily = $this->report('daily')['totals'];
        static::assertSame([1, 1, 3], [$daily['registrations'], $daily['customers'], $daily['orderCount']]);
        $customers = $this->report('new-customers')['totals'];
        static::assertSame([1, 2, 1], [$customers['registration'], $customers['newCustomersOrders'], $customers['oldCustomersOrders']]);
        static::assertEquals([66.67, 33.33], [$customers['newShare'], $customers['oldShare']]);
        $age = $this->report('customer-age')['rows'];
        static::assertSame([[(int) (new DateTimeImmutable('1980-05-01'))->diff(new DateTimeImmutable('today'))->y, 1]], array_map(static fn (array $row): array => [$row['age'], $row['number']], $age));
    }

    public function testCategoriesOpenLevelByLevel(): void
    {
        $this->signIn();
        // An article in two subcategories of the same category
        $template = $this->connection->fetchAssociative('SELECT * FROM s_categories WHERE id > 1 ORDER BY id LIMIT 1');
        static::assertIsArray($template);
        unset($template['id']);
        $category = fn (int $parent, string $name): int => $this->insertWithdrawalRow($this->connection, 's_categories', array_merge($template, ['parent' => $parent, 'description' => $name, 'active' => 1]));
        $top = $category(1, 'N5R 0');
        $first = $category($top, 'N5R 1');
        $second = $category($top, 'N5R 2');
        $article = $this->articleId();
        foreach ([[$top, $first], [$top, $second], [$first, $first], [$second, $second]] as [$id, $assigned]) {
            $this->connection->insert('s_articles_categories_ro', ['articleID' => $article, 'categoryID' => $id, 'parentCategoryID' => $assigned]);
        }
        $this->positions($this->order(['net' => 0, 'taxfree' => 0, 'currencyFactor' => 1]), ['articleID' => $article, 'price' => 10, 'quantity' => 1]);

        $rows = array_column($this->report('categories', '&limit=100')['rows'], null, 'name');
        static::assertEquals([20, 1, true], [$rows['N5R 0']['turnover'], $rows['N5R 0']['orderCount'], $rows['N5R 0']['hasChildren']]);
        $children = $this->report('categories', '&parent=' . $top);
        static::assertEqualsCanonicalizing(['N5R 1', 'N5R 2'], array_column($children['rows'], 'name'));
        static::assertSame([['parent' => (string) $top, 'label' => 'N5R 0']], $children['path']);
        $this->requestJson(400, 'GET', '/v1/reports/categories?parent=x');
        $this->requestJson(404, 'GET', '/v1/reports/categories?parent=999999999');
    }

    public function testReferrersAreWebsites(): void
    {
        $this->signIn();
        $this->order(['referer' => 'https://www.Example.org/a?q=1', 'invoice_amount' => 50, 'currencyFactor' => 1]);
        $this->order(['referer' => 'http://example.org:8080', 'invoice_amount' => 25, 'currencyFactor' => 1]);
        foreach (['https://www.example.org/?q=Rote%20Schuhe', 'https://www.example.org/?q=Rote%20Schuhe', 'https://example.org/b', 'https://example.org.evil.test/?q=x', 'mailto:x'] as $address) {
            $this->connection->insert('s_statistics_referer', ['datum' => self::DAY, 'referer' => $address]);
        }

        $turnover = $this->report('referrer-turnover')['rows'];
        static::assertEquals(['example.org', 75], [$turnover[0]['referrer'], $turnover[0]['turnover']]);
        $referrers = $this->report('referrers');
        static::assertSame(['example.org' => 3, 'example.org.evil.test' => 1], array_column($referrers['rows'], 'count', 'referrer'));
        static::assertSame(['referrer-urls', 'referrer-search-terms'], array_column($referrers['drills'], 'report'));
        static::assertSame([2, 1], array_column($this->report('referrer-urls', '&parent=example.org')['rows'], 'count'));
        static::assertSame([['keyword' => 'rote schuhe', 'count' => 2]], $this->report('referrer-search-terms', '&parent=example.org')['rows']);
        $this->requestJson(400, 'GET', '/v1/reports/referrer-urls');
    }

    public function testPluginsChangeQueriesAndAddColumns(): void
    {
        $this->signIn();
        $this->order(['invoice_amount' => 10, 'currencyFactor' => 1, 'invoice_shipping' => 4]);
        $this->order(['invoice_amount' => 30, 'currencyFactor' => 1, 'invoice_shipping' => 5, 'deviceType' => 'tablet']);
        $this->listen('AmountPerMonth', static fn (QueryBuilder $builder): QueryBuilder => $builder
            ->addSelect('SUM(orders.invoice_shipping) AS acmeShipping')
            ->andWhere("orders.deviceType != 'tablet'"));
        $this->listen('ProductSales', static fn (QueryBuilder $builder): QueryBuilder => $builder->addSelect('MAX(orders.deviceType) AS acmeDevice'));

        $month = $this->report('month');
        static::assertEquals([10, 4], [$month['totals']['turnover'], $month['rows'][0]['acmeShipping']]);
        static::assertSame(['acmeShipping', 'decimal'], [$month['columns'][4]['name'], $month['columns'][4]['type']]);
        $sold = $this->report('products-sold');
        static::assertFalse($sold['columns'][4]['sortable']);
        $this->requestJson(400, 'GET', '/v1/reports/products-sold?' . self::PERIOD . '&sort=acmeDevice');
    }

    public function testSearchTermsArePagedSortedAndLogged(): void
    {
        $this->signIn();
        foreach (['=1+1' => 3, 'n5r b' => 2, 'n5r c' => 1] as $term => $number) {
            for ($i = 0; $i < $number; ++$i) {
                $this->connection->insert('s_statistics_search', ['datum' => self::DAY . ' 23:59:59', 'searchterm' => $term, 'results' => $i, 'shop_id' => 1]);
            }
        }
        $second = $this->report('search-terms', '&limit=1&page=2');
        static::assertSame([['n5r b'], 3], [array_column($second['rows'], 'searchterm'), $second['total']]);
        static::assertSame(['countRequests' => 6], $second['totals'], 'Totals of all pages');
        static::assertNull($second['chart']);
        $behind = $this->report('search-terms', '&limit=1&page=9');
        static::assertSame([[], 3, ['countRequests' => 6]], [$behind['rows'], $behind['total'], $behind['totals']], 'A page behind the last one');
        static::assertSame(['n5r c', 'n5r b', '=1+1'], array_column($this->report('search-terms', '&sort=countRequests')['rows'], 'searchterm'));

        $logged = fn (): int => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_log WHERE `key` = ?', [ListExportLog::KEY]);
        $before = $logged();
        $file = $this->export('search-terms', 'csv');
        static::assertStringContainsString('n5r c', $file);
        static::assertStringContainsString("\n'=1+1", $file, 'A spreadsheet must not calculate what visitors typed in');
        static::assertSame($before + 1, $logged());
        static::assertStringStartsWith('PK', $this->export('search-terms', 'xlsx'));
        $this->export('month', 'csv');
        static::assertSame($before + 2, $logged());
    }

    public function testExportHasAllRowsInTheLanguageOfTheUser(): void
    {
        $this->signIn();
        $this->order(['invoice_amount' => 1234.5, 'currencyFactor' => 1]);
        $lines = explode("\n", trim($this->export('daily', 'csv')));

        static::assertCount(8, $lines);
        static::assertStringContainsString('(' . $this->report('daily')['currency'] . ')', $lines[0]);
        static::assertStringContainsString('2001-03-11', $lines[1]);
        static::assertMatchesRegularExpression('/2001-03-06"?[;,]"?1234[.,]5/', $lines[6]);
        $this->requestJson(400, 'GET', '/v1/reports/daily/export?format=pdf');
    }

    public function testPeriodIsLimited(): void
    {
        $this->signIn();
        $problem = $this->requestJson(422, 'GET', '/v1/reports/daily?from=2001-01-01&to=2003-01-02');
        static::assertSame(['period_too_long', 731], [$problem['code'], $problem['max']]);
        $this->requestJson(200, 'GET', '/v1/reports/month?from=2001-01-01&to=2003-01-02');
        foreach (['from=2001-02-30', 'from=2001-03-02&to=2001-03-01', 'to=heute', 'amount=x', 'sort=unknown', 'limit=101'] as $query) {
            $this->requestJson(400, 'GET', '/v1/reports/month?' . $query);
        }
        $default = $this->requestJson(200, 'GET', '/v1/reports/month');
        static::assertSame(29, (int) (new DateTimeImmutable($default['from']))->diff(new DateTimeImmutable($default['to']))->days);
    }

    public function testReportOfTheEnterpriseSearch(): void
    {
        PluginAutoloader::register();
        // The plugin is not installed in the test shop; a temporary table does not end the transaction
        $this->connection->executeStatement('CREATE TEMPORARY TABLE IF NOT EXISTS s_plugin_hq_enterprise_search_statistics (
            id INT AUTO_INCREMENT PRIMARY KEY, searchTerm VARCHAR(255) NOT NULL, shopId INT NOT NULL, lastSearchDate DATETIME NOT NULL, searchesCount INT NOT NULL, resultsCount INT NOT NULL)');
        foreach ([['a', 1, 5, 0, self::DAY], ['b', 1, 9, 0, self::DAY], ['a', 999, 7, 0, self::DAY], ['c', 1, 99, 3, self::DAY], ['d', 1, 99, 0, '2001-04-01']] as [$term, $shop, $searches, $results, $day]) {
            $this->insertWithdrawalRow($this->connection, 's_plugin_hq_enterprise_search_statistics', ['searchTerm' => $term, 'shopId' => $shop, 'lastSearchDate' => $day . ' 12:00:00', 'searchesCount' => $searches, 'resultsCount' => $results]);
        }
        $report = new EmptySearchesReport($this->connection);
        $query = static fn (array $shops, ?string $sort, int $limit): ReportQuery => new ReportQuery(new DateTimeImmutable('2001-03-05'), new DateTimeImmutable('2001-03-12'), $shops, sort: $sort, limit: $limit);

        $all = $report->load($query([], null, 2));
        static::assertSame([['b', 9], ['a', 7]], array_map(static fn (array $row): array => [$row['term'], $row['searches']], $all->rows));
        static::assertSame([3, ['searches' => 21]], [$all->total, $all->totals]);
        static::assertSame('Gelöschter Shop', $all->rows[1]['shop']);
        $shop = $report->load($query([1 => 'Shop'], 'term', 10));
        static::assertSame(['a', 'b'], array_column($shop->rows, 'term'));
        static::assertSame(self::DAY, $shop->rows[0]['last']);
        $this->connection->executeStatement('DROP TEMPORARY TABLE s_plugin_hq_enterprise_search_statistics');
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        $names = [];
        foreach ($this->requestJson(200, 'GET', '/v1/reports')['groups'] as $group) {
            array_push($names, ...array_column($group['reports'], 'name'));
        }

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    private function report(string $name, string $query = ''): array
    {
        return $this->requestJson(200, 'GET', '/v1/reports/' . $name . '?' . self::PERIOD . $query);
    }

    private function export(string $name, string $format): string
    {
        $response = $this->request('GET', '/v1/reports/' . $name . '/export?' . self::PERIOD . '&format=' . $format);
        static::assertSame(200, $response->getStatusCode());
        static::assertInstanceOf(BinaryFileResponse::class, $response);
        static::assertStringContainsString($name . '_2001-03-05_2001-03-11.' . $format, (string) $response->headers->get('Content-Disposition'));
        $path = $response->getFile()->getPathname();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    /**
     * @param array<string, string|int|float> $values
     */
    private function order(array $values): int
    {
        $id = $this->createOrder($this->connection, 'N5R' . bin2hex(random_bytes(4)), 1);
        $this->change('s_order', $values + ['ordertime' => self::DAY . ' 14:30:00', 'language' => 1, 'deviceType' => 'desktop'], 'id', $id);

        return $id;
    }

    /**
     * @param array<string, string|int|float> $values
     */
    private function positions(int $orderId, array $values): void
    {
        $this->change('s_order_details', $values, 'orderID', $orderId);
    }

    /**
     * @param array<string, string|int|float> $values
     */
    private function change(string $table, array $values, string $key, int $id): void
    {
        $columns = array_map(fn (string $column): string => $this->connection->quoteIdentifier($column) . ' = ?', array_keys($values));
        $this->connection->executeStatement(sprintf('UPDATE %s SET %s WHERE %s = ?', $table, implode(', ', $columns), $key), [...array_values($values), $id]);
    }

    private function articleId(): int
    {
        return (int) $this->connection->fetchOne('SELECT MIN(a.id) FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id INNER JOIN s_articles_supplier s ON s.id = a.supplierID');
    }

    private function secondShop(): int
    {
        return (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_core_shops WHERE id > 1');
    }

    /**
     * @param callable(QueryBuilder, mixed): QueryBuilder $listener
     */
    private function listen(string $event, callable $listener): void
    {
        $handler = new Enlight_Event_Handler_Default('Shopware_Analytics_' . $event, static fn (Enlight_Event_EventArgs $args): QueryBuilder => $listener($args->getReturn(), $args->get('subject')));
        $this->getContainer()->get('events')->registerListener($handler);
        $this->listeners[] = $handler;
    }
}
