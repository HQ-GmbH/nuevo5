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
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Article\MassEditCleanupCronSubscriber;
use Nuevo5\AdminApi\Article\MassEditRunCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware_Components_Config;

/**
 * Retention period of the runs of the mass editing (C3c12).
 */
class MassEditRunCleanerTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function provideDays(): iterable
    {
        yield 'integer' => [30, 30];
        yield 'zero' => [0, 0];
        yield 'string' => ['45', 45];
        yield 'string with spaces' => [' 7 ', 7];
        yield 'whole float' => [14.0, 14];
        yield 'capped' => [999999, MassEditRunCleaner::MAX_DAYS];
        yield 'negative' => [-5, MassEditRunCleaner::DEFAULT_DAYS];
        yield 'fraction' => [1.5, MassEditRunCleaner::DEFAULT_DAYS];
        yield 'text' => ['abc', MassEditRunCleaner::DEFAULT_DAYS];
        yield 'empty' => ['', MassEditRunCleaner::DEFAULT_DAYS];
        yield 'null' => [null, MassEditRunCleaner::DEFAULT_DAYS];
        yield 'boolean' => [true, MassEditRunCleaner::DEFAULT_DAYS];
    }

    #[DataProvider('provideDays')]
    public function testNormalizeDays(mixed $value, int $expected): void
    {
        static::assertSame($expected, MassEditRunCleaner::normalizeDays($value));
    }

    public function testCutoff(): void
    {
        $now = new DateTimeImmutable('2030-06-01 12:00:00');

        static::assertNull(MassEditRunCleaner::cutoff(0, $now));
        static::assertNull(MassEditRunCleaner::cutoff(-1, $now));
        static::assertSame('2030-03-03 12:00:00', MassEditRunCleaner::cutoff(90, $now)?->format('Y-m-d H:i:s'));
        static::assertSame('2030-05-31 12:00:00', MassEditRunCleaner::cutoff(1, $now)?->format('Y-m-d H:i:s'));
    }

    public function testRetentionDaysFromSetting(): void
    {
        $config = $this->createMock(Shopware_Components_Config::class);
        $config->expects(static::once())->method('get')->with(MassEditRunCleaner::CONFIG, MassEditRunCleaner::DEFAULT_DAYS)->willReturn('30');
        $cleaner = new MassEditRunCleaner(static::createStub(Connection::class), $config, new NullLogger());

        static::assertSame(30, $cleaner->retentionDays());
    }

    public function testZeroDaysTouchesNoRun(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::never())->method(static::anything());
        $cleaner = new MassEditRunCleaner($connection, static::createStub(Shopware_Components_Config::class), new NullLogger());

        static::assertSame([], $cleaner->candidates(0));
        static::assertSame(['days' => 0, 'found' => 0, 'deleted' => 0, 'busy' => 0, 'skipped' => 0], $cleaner->cleanup(0));
    }

    public function testCronJobEvent(): void
    {
        static::assertSame(['Shopware_CronJob_Nuevo5MassEditCleanup' => 'run'], MassEditCleanupCronSubscriber::getSubscribedEvents());
    }
}
