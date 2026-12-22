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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Controller\CronjobController;
use Nuevo5\AdminApi\Cronjob\CronjobEvents;
use Nuevo5\AdminApi\Cronjob\CronjobRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\ContainerAwareEventManager;
use Symfony\Component\DependencyInjection\Container;

/**
 * State of a cron job and the time a job gets to run with the next call of the cron.
 */
class CronjobTest extends TestCase
{
    /**
     * Services of plugins register their events in lower case, and not every service can be created during a request.
     */
    public function testEventsOfServicesKeepTheNameTheCronManagerNeeds(): void
    {
        $events = new ContainerAwareEventManager(new Container());
        $events->addListenerService('Shopware_CronJob_MyJob', ['service.missing', 'run']);
        $events->addListenerService('Shopware_CronJob_Finished_MyJob', ['service.missing', 'run']);
        $events->addListenerService('Other_Event', ['service.missing', 'run']);
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([]);
        $known = (new CronjobEvents($connection, $events))->known();

        static::assertSame(['shopware_cronjob_myjob'], array_keys($known));
        $name = $known['shopware_cronjob_myjob']['event'];
        static::assertSame('Shopware_CronJob_myjob', $name);
        // Stored as it is, the manager calls exactly this event
        static::assertSame($name, CronjobRepository::event($name));
        static::assertTrue((new CronjobEvents($connection, $events))->isHandled('MyJob'));
    }

    /**
     * @param array<string, mixed> $row
     */
    #[DataProvider('states')]
    public function testState(string $expected, array $row): void
    {
        $row = CronjobRepository::row($row + [
            'id' => 1, 'name' => 'Test', 'action' => 'test', 'data' => '', 'next_run' => date('Y-m-d H:i:s', time() + 600), 'last_start' => '2026-01-01 10:00:00',
            'last_end' => '2026-01-01 10:01:00', 'run_interval' => 60, 'active' => 1, 'disable_on_error' => 0, 'inform_template' => '', 'inform_mail' => '',
            'plugin_id' => null, 'plugin_name' => null, 'plugin_label' => null, 'working' => 0, 'run_ended' => 0,
        ]);

        static::assertSame($expected, CronjobRepository::state($row));
    }

    /**
     * @return iterable<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function states(): iterable
    {
        yield 'waiting' => ['waiting', []];
        yield 'due' => ['due', ['next_run' => '2026-01-01 00:00:00']];
        yield 'off' => ['inactive', ['active' => 0]];
        yield 'off and hanging' => ['inactive', ['active' => 0, 'last_end' => null]];
        yield 'running' => ['running', ['last_end' => null, 'working' => 1, 'run_ended' => 1]];
        yield 'ended without finishing' => ['stuck', ['last_end' => null, 'run_ended' => 1]];
        yield 'unknown' => ['unclear', ['last_end' => null]];
        yield 'failed' => ['failed', ['data' => serialize(['error' => 'No connection'])]];
        yield 'result' => ['waiting', ['data' => serialize(['rows' => 3])]];
    }

    /**
     * The regular times stay: the time moves by whole intervals.
     */
    public function testDueTime(): void
    {
        $next = '2026-12-23 03:00:00';
        $now = (int) strtotime('2026-12-22 10:00:00');

        static::assertSame(strtotime('2026-12-22 03:00:00'), CronjobController::dueTime($next, 86400, $now));
        static::assertSame(strtotime('2026-12-22 10:00:00'), CronjobController::dueTime($next, 3600, $now));
        static::assertSame($now, CronjobController::dueTime($next, 0, $now));
        static::assertSame($now, CronjobController::dueTime(null, 60, $now));
        static::assertSame(strtotime('2026-12-01 03:00:00'), CronjobController::dueTime('2026-12-01 03:00:00', 60, $now));
    }

    public function testEventOfAnAction(): void
    {
        static::assertSame('Shopware_CronJob_ArticleStock', CronjobRepository::event('article_stock'));
        static::assertSame('Shopware_CronJob_Search', CronjobRepository::event('Shopware_CronJob_Search'));
    }

    public function testDataNeverRestoresClasses(): void
    {
        static::assertNull(CronjobRepository::error('O:8:"stdClass":1:{s:5:"error";s:1:"x";}'));
        static::assertSame('x', CronjobRepository::error(serialize(['error' => 'x'])));
        static::assertFalse(CronjobRepository::result('broken'));
    }
}
