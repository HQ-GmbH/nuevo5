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

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Dashboard\BackendLink;
use Nuevo5\AdminApi\Dashboard\DashboardRegistry;
use Nuevo5\AdminApi\Dashboard\DashboardTask;
use Nuevo5\AdminApi\Dashboard\QueryTimeLimit;
use Nuevo5\AdminApi\Dashboard\QueryTooSlowException;
use Nuevo5\AdminApi\Dashboard\TaskResult;
use Nuevo5\AdminApi\Dashboard\Tile\TodoTile;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Withdrawal\WithdrawalInput;
use Nuevo5\Components\Withdrawal\WithdrawalService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Tests\Functional\Components\Withdrawal\WithdrawalFixtureTrait;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use stdClass;

/**
 * Start page: tiles by right, their figures compared with the lists they lead to, and the own note.
 */
class DashboardApiTest extends TestCase
{
    use AdminApiBehaviour;
    use WithdrawalFixtureTrait;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testRoutesNeedASession(): void
    {
        $this->assertRoutesNeedPrivileges('dashboard');
    }

    public function testAdministratorSeesAllTilesInTheDefaultOrder(): void
    {
        $this->signIn();
        $tiles = array_values(array_filter($this->requestJson(200, 'GET', '/v1/dashboard')['tiles'], static fn (array $tile): bool => $tile['plugin'] === null));

        static::assertSame(['setup', 'todo', 'sales', 'last', 'note', 'online', 'reviews', 'demand', 'oss', 'news'], array_column($tiles, 'name'));
        static::assertSame([true, true, true, true, true, false, false, false, false, false], array_column($tiles, 'visible'));
        foreach (['setup', 'todo', 'sales', 'last', 'note', 'online', 'reviews', 'demand', 'oss'] as $name) {
            static::assertSame($name, $this->requestJson(200, 'GET', '/v1/dashboard/tiles/' . $name)['name']);
        }
    }

    public function testMostWantedSoldOutArticles(): void
    {
        $this->connection->executeStatement('DELETE FROM s_articles_notification');
        $this->signInWithPrivileges(['notification' => ['read']]);
        static::assertSame(['demand'], array_column($this->requestJson(200, 'GET', '/v1/dashboard')['tiles'], 'name'));
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/dashboard/tiles/demand')['data']['articles']);

        $articles = $this->connection->fetchAllAssociative(
            'SELECT d.id, d.articleID, d.ordernumber FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.active = 1 AND d.active = 1 ORDER BY a.id LIMIT 7'
        );
        static::assertCount(7, $articles);
        foreach ($articles as $index => $article) {
            $this->connection->update('s_articles', ['notification' => $index === 6 ? 0 : 1], ['id' => (int) $article['articleID']]);
            $this->connection->update('s_articles_details', ['instock' => $index === 5 ? 3 : 0, 'minpurchase' => $index === 5 ? 1 : 2], ['id' => (int) $article['id']]);
            for ($number = 0; $number <= $index; ++$number) {
                $this->registerNotification($article['ordernumber'], $number);
            }
        }
        // Several units at once: too little stock is as good as none; whoever got a mail waits no longer
        $this->connection->update('s_articles_details', ['instock' => 1], ['id' => (int) $articles[0]['id']]);
        $this->registerNotification($articles[0]['ordernumber'], 9, 1);
        $this->registerNotification('N5-GONE', 1);

        $data = $this->requestJson(200, 'GET', '/v1/dashboard/tiles/demand')['data'];
        static::assertSame(
            array_map(static fn (int $index): array => [$articles[$index]['ordernumber'], $index + 1], [4, 3, 2, 1, 0]),
            array_map(static fn (array $row): array => [$row['articleNumber'], $row['waiting']], $data['articles'])
        );
        static::assertSame((int) $articles[4]['articleID'], $data['articles'][0]['articleId']);
        static::assertStringNotContainsString('example.org', json_encode($data, \JSON_THROW_ON_ERROR));

        $this->connection->update('s_articles_details', ['active' => 0], ['id' => (int) $articles[4]['id']]);
        static::assertSame($articles[3]['ordernumber'], $this->requestJson(200, 'GET', '/v1/dashboard/tiles/demand')['data']['articles'][0]['articleNumber']);
    }

    public function testTilesNeedTheirOwnRight(): void
    {
        $this->signInWithPrivileges(['widgets' => ['swag-sales-widget']]);

        static::assertSame(['sales'], array_column($this->requestJson(200, 'GET', '/v1/dashboard')['tiles'], 'name'));
        $this->requestJson(200, 'GET', '/v1/dashboard/tiles/sales');
        foreach (['setup', 'todo', 'last', 'note', 'online', 'reviews', 'demand', 'oss', 'news', 'unknown'] as $name) {
            $this->requestJson(404, 'GET', '/v1/dashboard/tiles/' . $name);
        }
        $this->requestJson(403, 'PUT', '/v1/dashboard/note', ['text' => 'x', 'changed' => null]);
    }

    public function testTasksNeedTheirOwnRight(): void
    {
        $this->signInWithPrivileges(['order' => ['read']]);
        static::assertSame(['ship-orders', 'clarify-orders', 'withdrawals', 'unassigned-withdrawals'], array_keys($this->tasks()));

        $this->signInWithPrivileges(['widgets' => ['swag-merchant-widget']]);
        static::assertSame(['merchant-requests'], array_keys($this->tasks()));
    }

    public function testCountsEqualTheLists(): void
    {
        $ready = $this->createOrder($this->connection, 'N5D' . bin2hex(random_bytes(4)), 1, 5);
        $this->connection->update('s_order', ['cleared' => 12], ['id' => $ready]);
        $this->createOrder($this->connection, 'N5D' . bin2hex(random_bytes(4)), 1, 8);
        $this->connection->executeStatement('UPDATE s_articles_details SET stockmin = instock + 1 WHERE id = (SELECT id FROM (SELECT MIN(d.id) AS id FROM s_articles_details d INNER JOIN s_articles a ON a.id = d.articleID) x)');
        $this->connection->update('s_user', ['validation' => 'H'], ['id' => 1]);
        $this->getContainer()->get(WithdrawalService::class)->submit(new WithdrawalInput('Max Mustermann', 'max@example.com', 'N5D-typo', '', []), 1, null);
        $this->signIn();
        $tasks = $this->tasks();

        foreach ([
            'ship-orders' => '/v1/orders?filter[orderStatusId]=5&filter[paymentStatusId]=12',
            'clarify-orders' => '/v1/orders?filter[orderStatusId]=8',
            'withdrawals' => '/v1/orders?filter[openWithdrawal]=true',
            'unassigned-withdrawals' => '/v1/orders/withdrawals?filter[processed]=false',
            'low-stock' => '/v1/articles?filter[belowStockMin]=true',
            'merchant-requests' => '/v1/customers?filter[merchantRequest]=true',
        ] as $task => $list) {
            static::assertFalse($tasks[$task]['failed'], $task);
            static::assertSame($this->requestJson(200, 'GET', $list . '&limit=1')['meta']['total'], $tasks[$task]['count'], $task);
        }
        static::assertGreaterThan(0, $tasks['ship-orders']['count']);
        static::assertGreaterThan(0, $tasks['clarify-orders']['count']);
        static::assertGreaterThan(0, $tasks['unassigned-withdrawals']['count']);
        static::assertNotNull($tasks['unassigned-withdrawals']['details']['oldest']);
        static::assertGreaterThan(0, $tasks['low-stock']['count']);
        static::assertGreaterThan(0, $tasks['merchant-requests']['count']);
    }

    public function testWithdrawalIsOpenUntilItIsProcessedOrTheOrderIsCancelledOrRefunded(): void
    {
        $this->signIn();
        $before = $this->tasks()['withdrawals']['count'];
        $number = 'N5D' . bin2hex(random_bytes(4));
        $orderId = $this->createOrder($this->connection, $number, 1);
        $positions = $this->positionIds($this->connection, $orderId);
        $service = $this->getContainer()->get(WithdrawalService::class);
        $service->submit(new WithdrawalInput('Max Mustermann', 'max@example.com', $number, '', [$positions[0]]), 1, 1);
        $service->submit(new WithdrawalInput('Max Mustermann', 'max@example.com', $number, '', [$positions[1]]), 1, 1);

        $task = $this->tasks()['withdrawals'];
        static::assertSame($before + 1, $task['count'], 'Two withdrawals of one order are one task');
        static::assertNotNull($task['details']['oldest']);

        $this->connection->update('s_nuevo5_withdrawal', ['processed_at' => '2026-01-02 03:04:05'], ['order_id' => $orderId]);
        static::assertSame($before, $this->tasks()['withdrawals']['count'], 'Marked as processed');
        $this->connection->update('s_nuevo5_withdrawal', ['processed_at' => null], ['order_id' => $orderId]);
        static::assertSame($before + 1, $this->tasks()['withdrawals']['count']);

        $this->connection->update('s_order', ['cleared' => 20], ['id' => $orderId]);
        static::assertSame($before, $this->tasks()['withdrawals']['count']);
        $this->connection->update('s_order', ['cleared' => 17, 'status' => 4], ['id' => $orderId]);
        static::assertSame($before, $this->tasks()['withdrawals']['count']);
    }

    public function testSalesUseTheCurrencyFactorAndLeaveOutCancelledOrders(): void
    {
        $this->signInWithPrivileges(['widgets' => ['swag-sales-widget']]);
        $before = $this->requestJson(200, 'GET', '/v1/dashboard/tiles/sales')['data'];
        $today = (string) $this->connection->fetchOne('SELECT CURDATE()');
        foreach ([[0, 300.0, 1.5, $today . ' 00:00:00'], [4, 999.0, 1.0, $today . ' 00:00:01'], [0, 50.0, 1.0, (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d') . ' 23:59:59']] as [$status, $amount, $factor, $time]) {
            $id = $this->createOrder($this->connection, 'N5D' . bin2hex(random_bytes(4)), 1, $status);
            $this->connection->update('s_order', ['invoice_amount' => $amount, 'currencyFactor' => $factor, 'ordertime' => $time], ['id' => $id]);
        }
        $after = $this->requestJson(200, 'GET', '/v1/dashboard/tiles/sales')['data'];

        static::assertEqualsWithDelta($before['today']['turnover'] + 200, $after['today']['turnover'], 0.001);
        static::assertSame($before['today']['orders'] + 1, $after['today']['orders']);
        static::assertEqualsWithDelta($before['yesterday']['turnover'] + 50, $after['yesterday']['turnover'], 0.001);
        static::assertSame($before['yesterday']['orders'] + 1, $after['yesterday']['orders']);
    }

    public function testLastOrdersAreTheFirstOfTheList(): void
    {
        $this->createOrder($this->connection, 'N5D' . bin2hex(random_bytes(4)), 1, -1);
        $this->signIn();
        $tile = $this->requestJson(200, 'GET', '/v1/dashboard/tiles/last')['data']['orders'];
        $list = $this->requestJson(200, 'GET', '/v1/orders?limit=3')['data'];

        static::assertSame(array_column($list, 'number'), array_column($tile, 'number'));
        static::assertSame(array_column($list, 'orderTime'), array_column($tile, 'orderTime'));
    }

    public function testNoteIsTheOneOfTheClassicBackendAndBelongsToTheUser(): void
    {
        $user = $this->signInWithPrivileges(['widgets' => ['swag-notice-widget']]);
        $note = $this->requestJson(200, 'GET', '/v1/dashboard/tiles/note')['data'];
        static::assertSame('', $note['text']);

        $saved = $this->requestJson(200, 'PUT', '/v1/dashboard/note', ['text' => 'Lager anrufen <b>', 'changed' => $note['changed']]);
        static::assertSame('Lager anrufen <b>', $this->connection->fetchOne('SELECT notes FROM s_plugin_widgets_notes WHERE userID = ?', [$user]));

        // Written by the widget of the classic backend
        $this->connection->update('s_plugin_widgets_notes', ['notes' => 'neu'], ['userID' => $user]);
        $problem = $this->requestJson(409, 'PUT', '/v1/dashboard/note', ['text' => 'alt', 'changed' => $saved['changed']]);
        static::assertSame('changed', $problem['code']);
        static::assertSame('neu', $this->requestJson(200, 'GET', '/v1/dashboard/tiles/note')['data']['text']);
        $forced = $this->requestJson(200, 'PUT', '/v1/dashboard/note', ['text' => 'alt', 'changed' => $saved['changed'], 'force' => true]);
        static::assertSame('alt', $forced['text']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_plugin_widgets_notes WHERE userID = ?', [$user]));

        $this->requestJson(422, 'PUT', '/v1/dashboard/note', ['text' => str_repeat('ä', 32768), 'changed' => $forced['changed']]);
        $problem = $this->requestJson(422, 'PUT', '/v1/dashboard/note', ['text' => 'Paket 📦 packen', 'changed' => $forced['changed']]);
        static::assertSame([['field' => 'text', 'code' => 'characters']], $problem['errors']);
        static::assertSame('alt', $this->requestJson(200, 'GET', '/v1/dashboard/tiles/note')['data']['text']);
        $this->requestJson(400, 'PUT', '/v1/dashboard/note', ['text' => 'ohne Stand']);

        $this->signInWithPrivileges(['widgets' => ['swag-notice-widget']]);
        static::assertSame('', $this->requestJson(200, 'GET', '/v1/dashboard/tiles/note')['data']['text']);
    }

    public function testFailingTaskDoesNotStopTheOthers(): void
    {
        $this->signIn();
        $identity = $this->getContainer()->get('auth')->getIdentity();
        static::assertInstanceOf(stdClass::class, $identity);
        $context = new AdminApiContext($identity, null, $this->getContainer()->get('acl'));
        $task = static fn (string $name, int $position, Closure $load): DashboardTask => new class($name, $position, $load) implements DashboardTask {
            /**
             * @param Closure(): TaskResult $load
             */
            public function __construct(private readonly string $name, private readonly int $position, private readonly Closure $load)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function position(): int
            {
                return $this->position;
            }

            public function rights(): array
            {
                return [['order', 'read']];
            }

            public function load(AdminApiContext $context, string $language): TaskResult
            {
                return ($this->load)();
            }
        };
        $registry = new DashboardRegistry([], [
            $task('acme-broken', 1, static fn (): TaskResult => throw new RuntimeException('broken')),
            $task('acme-works', 2, static fn (): TaskResult => new TaskResult(3, label: 'Prüfen', link: BackendLink::menu('Acme'))),
        ], new NullLogger());

        $tasks = (new TodoTile($registry, $this->getContainer()->get(QueryTimeLimit::class), new NullLogger()))->load($context, 'de')['tasks'];
        static::assertSame([true, false], array_column($tasks, 'failed'));
        static::assertSame([0, 3], array_column($tasks, 'count'));
        static::assertSame('Acme', $tasks[1]['link']['controller'] ?? null);
    }

    public function testSlowQueryIsStopped(): void
    {
        $limit = $this->getContainer()->get(QueryTimeLimit::class);
        static::assertSame(1, $limit->run(5000, fn (): int => (int) $this->connection->fetchOne('SELECT 1')));

        // Less than the query needs: the server has stopped it. MySQL does not guarantee that for every single query
        $seconds = [];
        do {
            $start = microtime(true);
            try {
                $limit->run(200, fn (): mixed => $this->connection->fetchOne('SELECT SLEEP(5) FROM s_core_shops LIMIT 1'));
                static::fail('A slow query is always reported.');
            } catch (QueryTooSlowException) {
                $seconds[] = microtime(true) - $start;
            }
        } while (end($seconds) >= 5 && \count($seconds) < 3);
        static::assertLessThan(5, end($seconds), (string) json_encode([$seconds, $this->connection->fetchAllKeyValue("SHOW SESSION STATUS LIKE 'Max%time%'")]));
    }

    private function registerNotification(string $number, int $person, int $send = 0): void
    {
        $this->connection->executeStatement(
            "INSERT INTO s_articles_notification (ordernumber, mail, date, send, language, shopLink) VALUES (?, ?, '2026-06-01 10:00:00', ?, '1', 'http://localhost/')",
            [$number, 'n5' . $person . '@example.org', $send]
        );
    }

    /**
     * @return array<string, array<string, mixed>> by name
     */
    private function tasks(): array
    {
        return array_column($this->requestJson(200, 'GET', '/v1/dashboard/tiles/todo')['data']['tasks'], null, 'name');
    }
}
