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
use Doctrine\DBAL\DriverManager;
use Enlight_Components_Cron_Job;
use Enlight_Components_Cron_Manager;
use Enlight_Event_Handler_Default;
use Nuevo5\AdminApi\ListExport\ListExportLog;
use Nuevo5\Components\Cron\CronjobRuns;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Document\DocumentLog;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware_Components_Cron_CronJob;
use Shopware_Plugins_Frontend_CronRefresh_Bootstrap;

/**
 * Cron jobs through the Admin API: state, release of hanging runs, run with the next call, protected jobs.
 */
class CronjobApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const EVENT = 'Shopware_CronJob_N5Test';

    private ?Connection $other = null;

    /**
     * @var list<Enlight_Event_Handler_Default>
     */
    private array $handlers = [];

    protected function tearDown(): void
    {
        $this->other?->close();
        $this->other = null;
        foreach ($this->handlers as $handler) {
            $this->getContainer()->get('events')->removeListener($handler);
        }
        $this->handlers = [];
    }

    public function testListAndSchema(): void
    {
        $this->signIn();
        $this->requestJson(200, 'GET', '/v1/cronjobs/schema');
        $list = $this->requestJson(200, 'GET', '/v1/cronjobs?limit=500&sort=-nextRunAt')['data'];
        $jobs = array_column($list, null, 'action');
        static::assertSame(['core', false], [$jobs['Nuevo5BackgroundRuns']['origin'] ?? $jobs['Shopware_CronJob_Nuevo5BackgroundRuns']['origin'], $jobs['Nuevo5BackgroundRuns']['deletable'] ?? false]);
        foreach ($list as $job) {
            $this->requestJson(200, 'GET', '/v1/cronjobs/' . $job['id']);
        }
        static::assertNotEmpty($this->requestJson(200, 'GET', '/v1/cronjobs?q=BackgroundRuns&filter[active]=1')['data']);
    }

    public function testListIsSortedAndSearchedByTheShownName(): void
    {
        $this->signIn();
        $this->connection()->insert('s_crontab', ['name' => 'n5 own', 'action' => 'Clear_ing', 'data' => '', '`interval`' => 60, 'active' => 0, 'inform_template' => '', 'inform_mail' => '', 'pluginID' => 0]);
        $list = $this->requestJson(200, 'GET', '/v1/cronjobs?limit=500')['data'];
        $titles = array_column($list, 'title', 'action');
        // An own job keeps its name although its action is like one of the shop
        static::assertSame(['Hintergrundverarbeitung', 'n5 own'], [$titles['Nuevo5BackgroundRuns'] ?? $titles['Shopware_CronJob_Nuevo5BackgroundRuns'], $titles['Clear_ing']]);
        // The order of the database, for the names of SQL and PHP
        $values = array_column($list, 'title');
        $sorted = $this->connection()->fetchFirstColumn('SELECT t.title FROM (' . implode(' UNION ALL ', array_fill(0, \count($values), 'SELECT ? COLLATE utf8mb4_unicode_ci AS title')) . ') t ORDER BY t.title', $values);
        static::assertSame($sorted, $values);
        static::assertSame(['Hintergrundverarbeitung'], array_column($this->requestJson(200, 'GET', '/v1/cronjobs?q=Hintergrundver')['data'], 'title'));
    }

    public function testCreateChangeAndDelete(): void
    {
        $this->signIn();
        $errors = $this->requestJson(422, 'POST', '/v1/cronjobs', ['name' => '', 'action' => 'with space', 'interval' => -1, 'active' => true, 'disableOnError' => false, 'informMail' => 'x', 'informTemplate' => 'n5unknown', 'nextRunAt' => 'tomorrow'])['errors'];
        static::assertSame(
            ['name' => 'required', 'interval' => 'min', 'action' => 'format', 'informTemplate' => 'unknown_record', 'informMail' => 'email', 'nextRunAt' => 'type'],
            array_column($errors, 'code', 'field')
        );
        $job = $this->requestJson(201, 'POST', '/v1/cronjobs', ['name' => 'n5 test', 'action' => 'n5_test', 'interval' => 3600, 'active' => true, 'disableOnError' => false, 'informMail' => '{$sConfig.sMAIL}', 'nextRunAt' => date('Y-m-d', time() + 5 * 86400) . 'T04:00:00']);
        static::assertSame(['own', true, false, 'waiting', false], [$job['origin'], $job['deletable'], $job['handled'], $job['state'], $job['blocked']]);

        // The same event under another spelling
        $errors = $this->requestJson(422, 'POST', '/v1/cronjobs', ['name' => 'n5', 'action' => self::EVENT, 'interval' => 1, 'active' => true, 'disableOnError' => false])['errors'];
        static::assertSame(['action' => 'taken'], array_column($errors, 'code', 'field'));

        $path = '/v1/cronjobs/' . $job['id'];
        $changed = $this->requestJson(200, 'PUT', $path, ['interval' => 60, 'changed' => $job['changed']]);
        static::assertSame([60, 'n5 test', $job['nextRunAt']], [$changed['interval'], $changed['name'], $changed['nextRunAt']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['interval' => 61, 'changed' => $job['changed']])['code']);
        $this->requestJson(400, 'PUT', $path, ['interval' => 61]);
        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(404, 'GET', $path);
        $this->requestJson(404, 'DELETE', $path);
    }

    public function testJobsOfTheShopAreProtected(): void
    {
        $this->signIn();
        foreach (['CleanupGuestCustomers', 'Nuevo5BackgroundRuns'] as $action) {
            $id = $this->idOf($action);
            static::assertSame('protected', $this->requestJson(409, 'DELETE', '/v1/cronjobs/' . $id)['code']);
            $job = $this->requestJson(200, 'GET', '/v1/cronjobs/' . $id);
            $errors = $this->requestJson(422, 'PUT', '/v1/cronjobs/' . $id, ['action' => 'n5other', 'changed' => $job['changed']])['errors'];
            static::assertSame(['action' => 'protected'], array_column($errors, 'code', 'field'));
        }
        // A plugin that is not installed any more leaves its job behind
        $id = $this->insert(['pluginID' => 999999]);
        $this->requestJson(204, 'DELETE', '/v1/cronjobs/' . $id);
    }

    public function testSwitchingOffTheBackgroundProcessingNeedsAConfirmation(): void
    {
        $this->signIn();
        $id = $this->idOf('Nuevo5BackgroundRuns');
        $this->connection()->update('s_crontab', ['active' => 1, '`interval`' => 60], ['id' => $id]);
        $path = '/v1/cronjobs/' . $id;
        $job = $this->requestJson(200, 'GET', $path);
        static::assertTrue($job['handled']);
        foreach ([['active' => false], ['interval' => 3600], ['nextRunAt' => date(DATE_ATOM, time() + 86400)]] as $change) {
            static::assertSame('background_runs', $this->requestJson(409, 'PUT', $path, $change + ['changed' => $job['changed']])['code']);
        }
        $this->requestJson(200, 'PUT', $path, ['active' => false, 'confirmed' => true, 'changed' => $job['changed']]);
        $this->connection()->executeStatement('UPDATE s_nuevo5_background_worker SET started_at = ?', ['2020-01-01 00:00:00']);
        $status = $this->requestJson(200, 'GET', '/v1/cronjobs/status');
        static::assertSame(['inactive', $id], [$status['background']['problem'], $status['background']['jobId']]);
        static::assertStringContainsString('php bin/console sw:cron:run', $status['command']);
    }

    public function testRunWithTheNextCallKeepsTheRegularTimes(): void
    {
        $this->signIn();
        // The next regular time after now: before 03:30 it is still today
        $next = date('Y-m-d H:i:s', (int) strtotime(time() < strtotime('today 03:30') ? 'today 03:30' : 'tomorrow 03:30'));
        $id = $this->insert(['`next`' => $next, '`interval`' => 86400]);
        $job = $this->requestJson(200, 'POST', '/v1/cronjobs/' . $id . '/run', []);
        static::assertSame('due', $job['state']);
        static::assertStringContainsString('T03:30:00', $job['nextRunAt']);

        $this->runJob($id);
        static::assertSame($next, $this->connection()->fetchOne('SELECT `next` FROM s_crontab WHERE id = ?', [$id]));

        $this->connection()->update('s_crontab', ['active' => 0], ['id' => $id]);
        static::assertSame('inactive', $this->requestJson(409, 'POST', '/v1/cronjobs/' . $id . '/run', [])['code']);
        $this->connection()->update('s_crontab', ['active' => 1, '`end`' => null], ['id' => $id]);
        static::assertSame('blocked', $this->requestJson(409, 'POST', '/v1/cronjobs/' . $id . '/run', [])['code']);
    }

    public function testARunIsNotedAndItsResultShown(): void
    {
        $this->signIn();
        $id = $this->insert();
        $seen = null;
        $this->listen(function () use ($id, &$seen): array {
            $seen = $this->connection()->fetchAssociative('SELECT r.started_at = c.`start` AS noted, r.finished_at, c.`end` AS ended, ' . CronjobRuns::workingSql('c.id') . ' AS working FROM s_crontab c INNER JOIN s_nuevo5_cronjob_runs r ON r.cronjob_id = c.id WHERE c.id = ?', [$id]);

            return ['rows' => 3, 'mail' => 'max@example.com'];
        });
        $this->runJob($id);

        static::assertIsArray($seen);
        static::assertSame([1, null, null, 1], [(int) $seen['noted'], $seen['finished_at'], $seen['ended'], (int) $seen['working']]);
        $job = $this->requestJson(200, 'GET', '/v1/cronjobs/' . $id);
        static::assertSame([['name' => 'rows', 'value' => '3'], ['name' => 'mail', 'value' => '***']], $job['result']);
        static::assertTrue($job['handled']);
        // The lock is free again for a process with another connection
        static::assertTrue(ShopLock::acquire($this->other(), CronjobRuns::lockName($id)));
    }

    public function testAFailedRunShowsItsReasonAndCanBeSwitchedOnAgain(): void
    {
        $this->signIn();
        // The first run of a job: there is no end of an earlier one
        $id = $this->insert(['disable_on_error' => 1, '`end`' => null]);
        $this->listen(static function (): bool {
            throw new RuntimeException('No connection, password=geheim');
        });
        try {
            $this->runJob($id);
            static::fail('The error was swallowed.');
        } catch (RuntimeException $exception) {
            static::assertStringContainsString('No connection', $exception->getMessage());
        }
        $path = '/v1/cronjobs/' . $id;
        $job = $this->requestJson(200, 'GET', $path);
        static::assertSame(['inactive', true, true, 'No connection, password=***'], [$job['state'], $job['blocked'], $job['safeToRelease'], $job['error']]);

        $job = $this->requestJson(200, 'PUT', $path, ['active' => true, 'clearResult' => true, 'changed' => $job['changed']]);
        static::assertSame([false, null, []], [$job['blocked'], $job['error'], $job['result']]);
    }

    public function testAWorkingRunIsNeverReleased(): void
    {
        $this->signIn();
        $id = $this->insert(['`start`' => '2026-12-22 10:00:00', '`end`' => null]);
        static::assertTrue(ShopLock::acquire($this->other(), CronjobRuns::lockName($id)));
        $path = '/v1/cronjobs/' . $id;
        $job = $this->requestJson(200, 'GET', $path);
        static::assertSame(['running', false, false], [$job['state'], $job['blocked'], $job['safeToRelease']]);
        static::assertSame('running', $this->requestJson(409, 'POST', $path . '/release', ['confirmed' => true])['code']);
        static::assertSame('running', $this->requestJson(409, 'PUT', $path, ['name' => 'x', 'changed' => $job['changed']])['code']);

        // The process is gone, the note proves it
        $this->connection()->insert(CronjobRuns::TABLE, ['cronjob_id' => $id, 'started_at' => '2026-12-22 10:00:00']);
        ShopLock::release($this->other(), CronjobRuns::lockName($id));
        static::assertSame(['stuck', true], array_values(array_intersect_key($this->requestJson(200, 'GET', $path), ['state' => 1, 'safeToRelease' => 1])));
        $job = $this->requestJson(200, 'POST', $path . '/release', []);
        static::assertSame([false, 'due'], [$job['blocked'], $job['state']]);
        static::assertSame('not_blocked', $this->requestJson(409, 'POST', $path . '/release', [])['code']);
    }

    public function testWithoutProofTheReleaseWarnsOfASecondRun(): void
    {
        $this->signIn();
        $id = $this->insert(['`start`' => '2026-12-22 10:00:00', '`end`' => null]);
        // The note belongs to another run
        $this->connection()->insert(CronjobRuns::TABLE, ['cronjob_id' => $id, 'started_at' => '2026-12-21 10:00:00']);
        $path = '/v1/cronjobs/' . $id;
        static::assertSame(['unclear', false], array_values(array_intersect_key($this->requestJson(200, 'GET', $path), ['state' => 1, 'safeToRelease' => 1])));
        static::assertSame('unclear', $this->requestJson(409, 'POST', $path . '/release', [])['code']);
        static::assertFalse($this->requestJson(200, 'POST', $path . '/release', ['confirmed' => true])['blocked']);
    }

    /**
     * The shop is delivered with jobs that delete accounts and orders and have neither end nor start: they are off, must
     * not look like a hanging run, and start only after somebody has switched them on.
     */
    public function testAJobThatNeverStartedIsSwitchedOff(): void
    {
        $this->signIn();
        $blocked = $this->requestJson(200, 'GET', '/v1/cronjobs/status')['blocked'];
        $id = $this->insert(['`start`' => null, '`end`' => null, '`next`' => null]);
        $path = '/v1/cronjobs/' . $id;
        $job = $this->requestJson(200, 'GET', $path);
        static::assertSame(['inactive', false, false], [$job['state'], $job['active'], $job['blocked']]);
        static::assertSame($blocked, $this->requestJson(200, 'GET', '/v1/cronjobs/status')['blocked']);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/cronjobs?q=N5Test&filter[active]=1')['data']);
        static::assertSame('not_blocked', $this->requestJson(409, 'POST', $path . '/release', ['confirmed' => true])['code']);
        static::assertSame('inactive', $this->requestJson(409, 'POST', $path . '/run', [])['code']);

        // Another change does not start it
        $job = $this->requestJson(200, 'PUT', $path, ['name' => 'n5 other', 'changed' => $job['changed']]);
        static::assertSame(['inactive', null, null], [$job['state'], $job['nextRunAt'], $job['lastEndAt']]);
        $job = $this->requestJson(200, 'PUT', $path, ['active' => true, 'changed' => $job['changed']]);
        static::assertSame(['due', true], [$job['state'], $job['active']]);
        static::assertCount(1, $this->requestJson(200, 'GET', '/v1/cronjobs?q=N5Test&filter[active]=1')['data']);

        // Without a next time the cron manager would not start it either
        $this->connection()->update('s_crontab', ['`next`' => null], ['id' => $id]);
        $job = $this->requestJson(200, 'GET', $path);
        static::assertSame('inactive', $job['state']);
        static::assertSame('due', $this->requestJson(200, 'PUT', $path, ['active' => true, 'changed' => $job['changed']])['state']);
    }

    public function testTheBackgroundProcessingCreatedAgainStaysProtected(): void
    {
        $this->signIn();
        $this->connection()->delete('s_crontab', ['id' => $this->idOf('Nuevo5BackgroundRuns')]);
        $job = $this->requestJson(201, 'POST', '/v1/cronjobs', ['name' => 'n5', 'action' => 'Shopware_CronJob_Nuevo5BackgroundRuns', 'interval' => 60, 'active' => true, 'disableOnError' => false]);
        static::assertSame(['core', false], [$job['origin'], $job['deletable']]);
        static::assertSame('protected', $this->requestJson(409, 'DELETE', '/v1/cronjobs/' . $job['id'])['code']);
    }

    /**
     * A second process starts the same job although the first still works: no run may count as ended later.
     */
    public function testTwoRunsAtTheSameTimeLeaveNoProof(): void
    {
        $id = $this->insert();
        static::assertTrue(ShopLock::acquire($this->other(), CronjobRuns::lockName($id)));
        $this->connection()->insert(CronjobRuns::TABLE, ['cronjob_id' => $id, 'started_at' => '2026-12-22 10:00:00']);

        static::assertFalse(CronjobRuns::start($this->connection(), $id));
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . CronjobRuns::TABLE . ' WHERE cronjob_id = ?', [$id]));
    }

    public function testFreeActions(): void
    {
        $this->signIn();
        static::assertNotContains('Shopware_CronJob_Nuevo5BackgroundRuns', array_column($this->requestJson(200, 'GET', '/v1/cronjobs/actions')['data'], 'action'));
        $this->listen(static fn (): bool => true);
        $actions = $this->requestJson(200, 'GET', '/v1/cronjobs/actions')['data'];
        static::assertContains(strtolower(self::EVENT), array_map('strtolower', array_column($actions, 'action')));
    }

    public function testTheCleanUpUsesTheRetentionPeriod(): void
    {
        $connection = $this->connection();
        foreach (['n5old', ListExportLog::KEY] as $key) {
            $connection->insert('s_core_log', ['type' => 'backend', '`key`' => $key, 'text' => 'n5old', '`date`' => date('Y-m-d H:i:s', time() - 40 * 86400), 'user' => '', 'ip_address' => '', 'user_agent' => '', 'value4' => '']);
        }
        $config = $this->getContainer()->get('config');
        $before = $config->get('nuevo5BackendLogDays');
        $exportBefore = $config->get('nuevo5ExportLogDays');
        $documentsBefore = $config->get('nuevo5DocumentLogYears');
        // The plugin comes with the shop, but is not installed everywhere
        require_once __DIR__ . '/../../../engine/Shopware/Plugins/Default/Frontend/CronRefresh/Bootstrap.php';
        $plugin = new Shopware_Plugins_Frontend_CronRefresh_Bootstrap('CronRefresh');
        $plugin->setCollection($this->getContainer()->get('plugins')->Frontend());
        $job = $this->getContainer()->get('cron')->getJobById($this->idOf('clearing'));
        static::assertInstanceOf(Enlight_Components_Cron_Job::class, $job);
        $args = new Shopware_Components_Cron_CronJob(['job' => $job]);
        try {
            $config->offsetSet('nuevo5ExportLogDays', 60);
            foreach ([0 => 1, 60 => 1, 30 => 0] as $days => $left) {
                $config->offsetSet('nuevo5BackendLogDays', $days);
                $plugin->onCronJobClearing($args);
                static::assertSame($left, (int) $connection->fetchOne("SELECT COUNT(*) FROM s_core_log WHERE `key` = 'n5old'"), $days . ' days');
            }
            // Entries about exports of personal data have a period of their own
            $exports = static fn (): int => (int) $connection->fetchOne("SELECT COUNT(*) FROM s_core_log WHERE text = 'n5old'");
            static::assertSame(1, $exports());
            foreach ([0 => 1, 60 => 1, 30 => 0] as $days => $left) {
                $config->offsetSet('nuevo5ExportLogDays', $days);
                $plugin->onCronJobClearing($args);
                static::assertSame($left, $exports(), $days . ' days, exports');
            }
            // The log of the documents has years, not days, and does not depend on the others
            $connection->insert(DocumentLog::LOG, ['document_id' => 1, 'order_id' => 1, 'document_number' => 'n5old', 'type_id' => 1, 'type_name' => '', 'action' => 'created', 'origin' => 'user', 'user_name' => '', 'reference' => '', 'created_at' => ((int) date('Y') - 9) . '-12-31 23:59:59']);
            foreach ([0 => 1, 10 => 1, 9 => 1, 1 => 0] as $years => $left) {
                $config->offsetSet('nuevo5DocumentLogYears', $years);
                $plugin->onCronJobClearing($args);
                static::assertSame($left, (int) $connection->fetchOne('SELECT COUNT(*) FROM ' . DocumentLog::LOG . " WHERE document_number = 'n5old'"), $years . ' years, documents');
            }
        } finally {
            $config->offsetSet('nuevo5BackendLogDays', $before);
            $config->offsetSet('nuevo5ExportLogDays', $exportBefore);
            $config->offsetSet('nuevo5DocumentLogYears', $documentsBefore);
        }
    }

    /**
     * @param array<string, int|string|null> $values
     */
    private function insert(array $values = []): int
    {
        $row = $values + [
            'name' => 'n5 test', 'action' => 'N5Test', 'data' => '', '`next`' => '2026-01-01 00:00:00', '`start`' => null, '`interval`' => 60, 'active' => 1,
            'disable_on_error' => 0, '`end`' => '2026-01-01 00:00:00', 'inform_template' => '', 'inform_mail' => '', 'pluginID' => 0,
        ];
        $this->connection()->executeStatement(
            'INSERT INTO s_crontab (name, action, data, `next`, `start`, `interval`, active, disable_on_error, `end`, inform_template, inform_mail, pluginID) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$row['name'], $row['action'], $row['data'], $row['`next`'], $row['`start`'], $row['`interval`'], $row['active'], $row['disable_on_error'], $row['`end`'], $row['inform_template'], $row['inform_mail'], $row['pluginID']]
        );

        return (int) $this->connection()->lastInsertId();
    }

    private function runJob(int $id): void
    {
        $manager = $this->getContainer()->get('cron');
        static::assertInstanceOf(Enlight_Components_Cron_Manager::class, $manager);
        $job = $manager->getJobById($id);
        static::assertInstanceOf(Enlight_Components_Cron_Job::class, $job);
        $manager->runJob($job);
    }

    private function listen(callable $listener): void
    {
        $handler = new Enlight_Event_Handler_Default(self::EVENT, $listener);
        $this->handlers[] = $handler;
        $this->getContainer()->get('events')->registerListener($handler);
    }

    private function idOf(string $action): int
    {
        $id = $this->connection()->fetchOne('SELECT id FROM s_crontab WHERE action IN (?, ?)', [$action, 'Shopware_CronJob_' . ucfirst($action)]);
        static::assertNotFalse($id);

        return (int) $id;
    }

    /**
     * Another process: locks belong to a connection.
     */
    private function other(): Connection
    {
        if ($this->other === null) {
            // The connection of the shop wraps the shared PDO instance
            $config = $this->getContainer()->getParameter('shopware.db');
            static::assertIsArray($config);
            $this->other = DriverManager::getConnection(array_filter([
                'driver' => 'pdo_mysql',
                'host' => (string) $config['host'],
                'port' => (int) ($config['port'] ?? 0),
                'unix_socket' => (string) ($config['unix_socket'] ?? ''),
                'dbname' => (string) $config['dbname'],
                'user' => (string) $config['username'],
                'password' => (string) $config['password'],
            ]));
        }

        return $this->other;
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
