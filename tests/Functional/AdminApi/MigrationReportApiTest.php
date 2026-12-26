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

use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Nuevo5\AdminApi\Maintenance\MaintenanceShops;
use Nuevo5\AdminApi\Maintenance\PageRequests;
use Nuevo5\AdminApi\Migration\KeyFigures;
use Nuevo5\AdminApi\Migration\MigrationReport;
use Nuevo5\AdminApi\Migration\MigrationState;
use Nuevo5\AdminApi\Migration\ShopPages;
use Nuevo5\AdminApi\Theme\ThemeWarmUp;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Report after the change from Shopware 5 (docs/backend/migration-report.md).
 */
class MigrationReportApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    private string $directory;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->directory = sys_get_temp_dir() . '/n5_migration_' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
        parent::tearDown();
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('migration-report');
    }

    public function testReportWithoutTheAssistant(): void
    {
        $this->signInWithPrivileges(['config' => ['read']]);
        $report = $this->requestJson(200, 'GET', '/v1/migration-report');

        static::assertNull($report['migration']);
        static::assertSame([], $report['figures']);
        static::assertSame(['migration', 'findings', 'orders', 'figures', 'plugins', 'coreFiles', 'notes'], array_keys($report));
    }

    public function testComparesWithTheOldShop(): void
    {
        $before = [];
        foreach (KeyFigures::QUERIES as $key => $sql) {
            $before[$key] = (string) ($this->connection->fetchOne($sql) ?? 0);
        }
        $before['pages'] = (string) ((int) ($before['pages'] ?? 1) - 1);
        $before['customers'] = (string) ((int) ($before['customers'] ?? 0) + 1);
        unset($before['media']);
        $this->connection->insert('s_core_plugins', ['namespace' => 'Core', 'name' => 'N5TestOld', 'label' => 'Old', 'source' => '', 'active' => 0, 'installation_date' => '2020-01-01 00:00:00', 'version' => '1.0']);
        $this->state('a', [
            'figures' => ['before' => $before],
            'disabled' => ['N5TestOld', 'N5TestGone'],
            'plugins' => [
                ['name' => 'N5TestOld', 'label' => 'Old', 'version' => '1.0', 'outcome' => 'geht nach Anpassung', 'license' => 'MIT', 'reasons' => ['Grund']],
                ['name' => 'N5TestGone', 'version' => '2.0', 'outcome' => 'blockiert'],
                ['name' => 'N5TestKept', 'version' => '3.0', 'outcome' => 'geht'],
            ],
            'core' => ['changed' => ['engine/a.php'], 'added' => ['engine/b.php'], 'missing' => ['engine/c.php']],
            'notes' => ['Hinweis'],
        ]);
        touch($this->directory . '/nuevo5-umstieg.php');

        $report = $this->report();
        static::assertSame('9.9.9', $report['migration']['version'] ?? null);
        $results = array_column($report['figures'], 'result', 'key');
        static::assertSame(['customers' => 'different', 'media' => 'unknown', 'pages' => 'more'], array_diff($results, ['same']));
        static::assertSame([
            ['name' => 'N5TestOld', 'label' => 'Old', 'version' => '1.0', 'outcome' => 'adaptable', 'license' => 'MIT', 'reasons' => ['Grund'], 'active' => false, 'installed' => true],
            ['name' => 'N5TestGone', 'label' => 'N5TestGone', 'version' => '2.0', 'outcome' => 'blocked', 'license' => '', 'reasons' => [], 'active' => false, 'installed' => false],
        ], $report['plugins']);
        static::assertSame(['engine/a.php', 'engine/b.php'], $report['coreFiles']);
        static::assertSame(['Hinweis'], $report['notes']);
        $findings = array_column($report['findings'], 'names', 'code');
        static::assertSame(['nuevo5-umstieg.php'], $findings['leftover_assistant']);
        static::assertSame(['files/backup/nuevo5-umstieg-' . str_repeat('a', 7) . '…'], $findings['leftover_backup']);
    }

    public function testOnlyTheLatestFinishedMigrationCounts(): void
    {
        $this->state('a', ['started' => '2026-01-01 10:00:00', 'package' => ['version' => '1.0.0']]);
        $this->state('b', ['started' => '2026-03-01 10:00:00', 'package' => ['version' => '3.0.0']]);
        $this->state('c', ['started' => '2026-04-01 10:00:00', 'phase' => 'returned']);
        file_put_contents($this->directory . '/files/backup/nuevo5-umstieg-' . str_repeat('c', 24) . '/stand.json', '{');

        static::assertSame('3.0.0', $this->report()['migration']['version'] ?? null);
    }

    public function testNamesWhatPreventsOrders(): void
    {
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET active = 0');
        $this->connection->executeStatement('UPDATE s_core_paymentmeans SET active = 0');
        $codes = array_column(array_filter($this->report()['findings'], static fn (array $finding): bool => $finding['severity'] === 'problem'), 'code');
        static::assertSame(['no_shipping', 'no_payment'], $codes);

        // The plugin of the payment method no longer exists
        $this->connection->insert('s_core_paymentmeans', ['name' => 'n5_test', 'description' => 'Old payment', 'template' => '', 'class' => '', '`table`' => '', 'hide' => 0, 'additionaldescription' => '', 'debit_percent' => 0, 'surcharge' => 0, 'surchargestring' => '', 'position' => 0, 'active' => 1, 'esdactive' => 0, 'embediframe' => '', 'hideprospect' => 0, 'pluginID' => 99999999]);
        $findings = array_column($this->report()['findings'], 'names', 'code');
        static::assertSame(['Old payment'], $findings['payment_without_plugin']);
        static::assertArrayNotHasKey('no_payment', $findings);
        static::assertArrayNotHasKey('payment_unclear', $findings);

        // A plugin that does not link its payment methods
        $this->connection->executeStatement("UPDATE s_core_paymentmeans SET pluginID = NULL WHERE name = 'n5_test'");
        $this->connection->insert('s_core_plugins', ['namespace' => 'ShopwarePlugins', 'name' => 'N5OldPayment', 'label' => 'Old payment plugin', 'source' => '', 'active' => 0, 'added' => '2020-01-01', 'installation_date' => '2020-01-01', 'version' => '1.0.0', 'capability_update' => 1, 'capability_install' => 1, 'capability_enable' => 1, 'capability_secure_uninstall' => 1]);
        $findings = array_column($this->report()['findings'], 'names', 'code');
        static::assertSame(['Old payment'], $findings['payment_unclear']);
        static::assertArrayNotHasKey('payment_without_plugin', $findings);
    }

    public function testShopsAreOpenedAndReasonsNamed(): void
    {
        $main = $this->shops([new Response(200, ['Content-Type' => 'text/html'], 'ok')])[0];
        static::assertNull($main['problem']);
        static::assertIsBool($main['theme']);
        static::assertStringStartsWith('http', $main['url']);

        static::assertSame('shop_unreachable', $this->shops([new ConnectException('no', new Request('GET', '/'))])[0]['problem']);
        static::assertSame('shop_maintenance', $this->shops([new Response(503)])[0]['problem']);
    }

    /**
     * @param list<Response|ConnectException> $answers of the first shop, the others answer
     *
     * @return list<array{id: int, name: string, url: string, problem: string|null, theme: bool|null}>
     */
    private function shops(array $answers): array
    {
        $container = $this->getContainer();
        $handler = new MockHandler([...$answers, ...array_fill(0, 20, new Response(200))]);

        return (new ShopPages(
            new MaintenanceShops($container, $this->connection, $container->get('models')),
            new PageRequests(new Client(['handler' => HandlerStack::create($handler)]), new Enlight_Event_EventManager(), new NullLogger()),
            $container->get(ThemeWarmUp::class)
        ))->check();
    }

    /**
     * @return array<string, mixed>
     */
    private function report(): array
    {
        return (new MigrationReport($this->connection, new MigrationState($this->directory), new KeyFigures($this->connection)))->read();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function state(string $letter, array $data): void
    {
        $directory = $this->directory . '/files/backup/nuevo5-umstieg-' . str_repeat($letter, 24);
        mkdir($directory, 0777, true);
        file_put_contents($directory . '/stand.json', json_encode($data + ['format' => 1, 'phase' => 'updating', 'started' => date(\DATE_ATOM), 'package' => ['version' => '9.9.9']]));
    }
}
