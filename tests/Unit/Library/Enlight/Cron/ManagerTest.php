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

namespace Shopware\Tests\Unit\Library\Enlight\Cron;

use ArrayObject;
use Enlight_Components_Cron_Adapter;
use Enlight_Components_Cron_Job;
use Enlight_Components_Cron_Manager;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the cron manager stores as the result of a run.
 */
class ManagerTest extends TestCase
{
    private const EVENT = 'Shopware_CronJob_N5Test';

    public function testSuccessWithoutResultClearsTheEarlierError(): void
    {
        $job = $this->job('');
        $errors = new ArrayObject([new RuntimeException('No connection')]);
        $events = new Enlight_Event_EventManager();
        $events->addListener(self::EVENT, static function () use ($errors): void {
            foreach ($errors as $error) {
                throw $error;
            }
        });
        $manager = new Enlight_Components_Cron_Manager(static::createStub(Enlight_Components_Cron_Adapter::class), $events);

        try {
            $manager->runJob($job);
            static::fail('The error is passed on');
        } catch (RuntimeException $exception) {
            static::assertSame('No connection', $exception->getMessage());
        }
        static::assertSame(['error' => 'No connection'], $job->getData());

        $errors->exchangeArray([]);
        $manager->runJob($job);
        static::assertNull($job->getData());
    }

    public function testOtherDataStays(): void
    {
        $manager = new Enlight_Components_Cron_Manager(static::createStub(Enlight_Components_Cron_Adapter::class), new Enlight_Event_EventManager());

        $job = $this->job(['lastId' => 7]);
        $manager->runJob($job);
        static::assertSame(['lastId' => 7], $job->getData());
    }

    public function testDataWrittenByTheJobItselfStays(): void
    {
        $events = new Enlight_Event_EventManager();
        $events->addListener(self::EVENT, static function (Enlight_Event_EventArgs $args): void {
            $args->get('job')->setData(['error' => 'Partly done']);
        });
        $manager = new Enlight_Components_Cron_Manager(static::createStub(Enlight_Components_Cron_Adapter::class), $events);

        $job = $this->job(['error' => 'No connection']);
        $manager->runJob($job);
        static::assertSame(['error' => 'Partly done'], $job->getData());
    }

    public function testReturnedResultReplacesTheError(): void
    {
        $events = new Enlight_Event_EventManager();
        $events->addListener(self::EVENT, static fn (): array => ['rows' => 3]);
        $manager = new Enlight_Components_Cron_Manager(static::createStub(Enlight_Components_Cron_Adapter::class), $events);

        $job = $this->job(['error' => 'No connection']);
        $manager->runJob($job);
        static::assertSame(['rows' => 3], $job->getData());
    }

    private function job(mixed $data): Enlight_Components_Cron_Job
    {
        return new Enlight_Components_Cron_Job([
            'id' => 1, 'name' => 'Test', 'action' => self::EVENT, 'data' => $data, 'next' => '2026-01-01 00:00:00', 'start' => null, 'end' => '2026-01-01 00:00:00',
            'interval' => 60, 'active' => true, 'disable_on_error' => false,
        ]);
    }
}
