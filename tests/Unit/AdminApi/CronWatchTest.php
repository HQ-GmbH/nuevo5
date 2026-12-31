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

use Nuevo5\AdminApi\Cronjob\CronjobRepository;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlertSettings;
use Nuevo5\AdminApi\SystemCheck\Cron\CronWatch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which state of the cron jobs is a problem (docs/backend/system-check.md, "Cronjobs").
 *
 * @phpstan-import-type CronjobRow from CronjobRepository
 */
class CronWatchTest extends TestCase
{
    private const HOUR = 3600;

    /**
     * @param list<array<string, mixed>> $jobs
     * @param list<string>               $expected
     */
    #[DataProvider('states')]
    public function testProblems(array $jobs, array $expected, ?string $background = null, ?int $backgroundJob = null): void
    {
        $rows = [];
        foreach ($jobs as $index => $job) {
            $rows[] = $this->job(['id' => $index + 1] + $job);
        }
        $found = CronWatch::find($rows, ['problem' => $background, 'jobId' => $backgroundJob], self::HOUR, time());
        static::assertSame($expected, array_column($found['problems'], 'key'));
    }

    /**
     * Times are seconds from now.
     *
     * @return iterable<string, array{0: list<array<string, mixed>>, 1: list<string>, 2?: string|null, 3?: int|null}>
     */
    public static function states(): iterable
    {
        $error = serialize(['error' => 'x']);
        yield 'healthy' => [[[], ['next' => -600]], []];
        yield 'nothing starts' => [[['next' => -7200, 'start' => -10800]], ['cron']];
        yield 'just before the threshold' => [[['next' => -3500, 'start' => -10800]], []];
        yield 'never started' => [[['next' => -7200, 'start' => null]], ['not_set_up']];
        yield 'new shop, nothing is late yet' => [[['start' => null]], ['not_set_up'], 'not_running', 1];
        yield 'new shop, everything waits' => [[['next' => -7200, 'start' => null], ['next' => -9000, 'start' => null]], ['not_set_up'], 'not_running', 1];
        yield 'new shop without the background processing' => [[['next' => -7200, 'start' => null]], ['not_set_up', 'background'], 'missing'];
        yield 'new shop, nothing is due' => [[['start' => null]], []];
        yield 'started once' => [[['next' => -7200, 'start' => null], ['start' => -90000]], ['cron'], 'not_running', 1];
        yield 'one works, so the call of the server works' => [[['next' => -7200], ['start' => -7200, 'end' => null, 'working' => true]], ['starving']];
        yield 'others start' => [[['next' => -7200, 'start' => -90000], ['start' => -60]], ['starving']];
        yield 'works for hours' => [[['start' => -22000, 'end' => null, 'working' => true]], ['long-1']];
        yield 'hangs and holds up everything' => [[['next' => -7200], ['start' => -22000, 'end' => null, 'working' => true]], ['cron', 'long-2']];
        yield 'interrupted' => [[['end' => null, 'runEnded' => true]], ['stuck-1']];
        yield 'perhaps interrupted' => [[['end' => null]], ['stuck-1']];
        yield 'last run failed' => [[['data' => $error]], ['failed-1']];
        yield 'switched off after an error' => [[['active' => false, 'disableOnError' => true, 'data' => $error]], ['disabled-1']];
        yield 'switched off by hand' => [[['active' => false, 'disableOnError' => true]], []];
        yield 'switched off by hand after an error' => [[['active' => false, 'data' => $error]], []];
        yield 'background processing missing' => [[[]], ['background'], 'missing'];
        yield 'background processing stands with everything else' => [[['next' => -7200, 'start' => -10800]], ['cron'], 'not_running', 1];
        yield 'background processing was interrupted' => [[['end' => null, 'runEnded' => true]], ['stuck-1'], 'blocked', 1];
    }

    public function testDeliveredStartIsNoStart(): void
    {
        $row = [
            'id' => '1', 'name' => 'Geburtstagsgruß', 'action' => 'birthday', 'data' => '', 'next_run' => '2010-10-16 23:42:58',
            'last_start' => '2010-10-16 12:34:32', 'last_end' => '2010-10-16 12:34:32', 'run_interval' => '86400', 'active' => '1',
            'disable_on_error' => '1', 'inform_template' => '', 'inform_mail' => '', 'plugin_id' => null, 'plugin_name' => null,
            'plugin_label' => null, 'working' => '0', 'run_ended' => '0',
        ];
        static::assertNull(CronjobRepository::row($row)['start']);
        static::assertSame(CronjobRepository::STATE_DUE, CronjobRepository::state(CronjobRepository::row($row)));
        static::assertNotNull(CronjobRepository::row(['last_end' => null] + $row)['start'], 'an interrupted run stays one');
        static::assertSame('2010-10-17 00:00:01', CronjobRepository::row(['last_start' => '2010-10-17 00:00:01'] + $row)['start']);
        $found = CronWatch::find([CronjobRepository::row($row)], ['problem' => 'not_running', 'jobId' => 1], self::HOUR, time());
        static::assertSame([CronWatch::NOT_SET_UP], array_column($found['problems'], 'type'));
        static::assertFalse(CronWatch::isSerious(CronWatch::NOT_SET_UP));
    }

    public function testWorkingJobsAreNamed(): void
    {
        $found = CronWatch::find([$this->job(['id' => 4, 'end' => null, 'working' => true]), $this->job(['id' => 5])], ['problem' => null, 'jobId' => null], self::HOUR, time());
        static::assertSame([4], $found['working']);
    }

    public function testJobsHaveTheNamesOfTheList(): void
    {
        $names = static fn (array $found): array => array_column($found['problems'], 'jobName');
        $failed = ['data' => serialize(['error' => 'x'])];
        $jobs = [$this->job(['id' => 4, 'name' => 'Check Eol', 'action' => 'Shopware_CronJob_Nuevo5PriceHistory'] + $failed), $this->job(['id' => 5, 'name' => 'Eigener Job'] + $failed)];
        static::assertSame(
            [['de' => 'Preisverlauf', 'en' => 'Price history'], ['de' => 'Eigener Job', 'en' => 'Eigener Job']],
            $names(CronWatch::find($jobs, ['problem' => null, 'jobId' => null], self::HOUR, time()))
        );
    }

    public function testAddressOfTheInstallationIsNoProposal(): void
    {
        static::assertNull(CronAlertSettings::suggestion('info@example.com'));
        static::assertNull(CronAlertSettings::suggestion(''));
        static::assertSame('shop@example.org', CronAlertSettings::suggestion('shop@example.org'));
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return CronjobRow
     */
    private function job(array $values): array
    {
        foreach (['next', 'start', 'end'] as $field) {
            if (\is_int($values[$field] ?? null)) {
                $values[$field] = date('Y-m-d H:i:s', time() + $values[$field]);
            }
        }

        /** @var CronjobRow $job */
        $job = $values + [
            'id' => 1, 'name' => 'Job', 'action' => 'N5Test', 'data' => '',
            'next' => date('Y-m-d H:i:s', time() + 600), 'start' => date('Y-m-d H:i:s', time() - self::HOUR * 2), 'end' => date('Y-m-d H:i:s', time() - self::HOUR * 2),
            'interval' => 600, 'active' => true, 'disableOnError' => false, 'informTemplate' => '', 'informMail' => '',
            'pluginId' => null, 'pluginName' => null, 'pluginLabel' => null, 'working' => false, 'runEnded' => false,
        ];

        return $job;
    }
}
