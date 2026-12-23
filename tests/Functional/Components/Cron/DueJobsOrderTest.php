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

namespace Shopware\Tests\Functional\Components\Cron;

use Doctrine\DBAL\Connection;
use Enlight_Components_Cron_Adapter_DBAL;
use Enlight_Components_Cron_Manager;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Which due job a call of the cron jobs starts first: no job may keep the others waiting for ever.
 */
class DueJobsOrderTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const EVENT = 'Shopware_CronJob_N5Order_';

    protected function setUp(): void
    {
        $this->connection()->executeStatement('UPDATE s_crontab SET active = 0');
    }

    public function testTheLongestWaitingJobComesFirst(): void
    {
        $first = $this->insert('Second', '-2 hours');
        $second = $this->insert('Third', '-1 hour');
        $third = $this->insert('First', '-3 hours');
        $this->insert('NotDue', '+1 hour');
        $sameTime = $this->insert('ThirdToo', '-1 hour');

        $adapter = new Enlight_Components_Cron_Adapter_DBAL($this->connection());
        $order = [];
        for ($i = 0; $i < 4; ++$i) {
            $order[] = (int) $adapter->getNextJob()?->getId();
        }
        static::assertSame([$third, $first, $second, $sameTime], $order);
    }

    /**
     * The call ends with the error, and the next one comes when the failing job is due again.
     */
    public function testAJobThatAlwaysFailsDoesNotBlockTheOthers(): void
    {
        $this->insert('Failing', '-1 minute', 300);
        $waiting = [$this->insert('Daily', '-3 hours', 86400), $this->insert('Hourly', '-2 hours', 3600)];
        $done = [];
        $events = new Enlight_Event_EventManager();
        $events->addListener(self::EVENT . 'Failing', static function (): never {
            throw new RuntimeException('No connection');
        });
        foreach (['Daily', 'Hourly'] as $name) {
            $events->addListener(self::EVENT . $name, static function (Enlight_Event_EventArgs $args) use (&$done): bool {
                $done[] = (int) $args->get('job')->getId();

                return true;
            });
        }

        for ($call = 0; $call < 2; ++$call) {
            $manager = new Enlight_Components_Cron_Manager(new Enlight_Components_Cron_Adapter_DBAL($this->connection()), $events);
            try {
                while (($job = $manager->getNextJob()) !== null) {
                    $manager->runJob($job);
                }
            } catch (RuntimeException) {
                $this->connection()->update('s_crontab', ['next' => date('Y-m-d H:i:s', time() - 1)], ['name' => 'Failing']);
            }
        }
        static::assertSame($waiting, $done);
    }

    private function insert(string $name, string $next, int $interval = 3600): int
    {
        $this->connection()->insert('s_crontab', [
            'name' => $name,
            'action' => self::EVENT . $name,
            'data' => '',
            'next' => date('Y-m-d H:i:s', (int) strtotime($next)),
            '`interval`' => $interval,
            'active' => 1,
            'disable_on_error' => 0,
            '`end`' => '2026-01-01 00:00:00',
            'inform_template' => '',
            'inform_mail' => '',
        ]);

        return (int) $this->connection()->lastInsertId();
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
