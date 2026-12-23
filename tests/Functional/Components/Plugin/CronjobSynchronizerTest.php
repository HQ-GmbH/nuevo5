<?php

declare(strict_types=1);
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 */

namespace Shopware\Tests\Functional\Components\Plugin;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Plugin\CronjobSynchronizer;
use Shopware\Models\Plugin\Plugin;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class CronjobSynchronizerTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PLUGIN_ID = 987654;

    public function testInstallTakesTheDefaultsOfThePackage(): void
    {
        $this->synchronize(['interval' => 3600]);

        static::assertSame(['name' => 'Example', 'active' => 1, 'interval' => 3600, 'disable_on_error' => 1], $this->storedJob());
    }

    public function testUpdateKeepsIntervalAndStateOfTheOperator(): void
    {
        $this->synchronize(['interval' => 3600]);
        // As the forms of the backend store it; the first run adds the prefix to the name of the event
        $this->connection()->update('s_crontab', ['`interval`' => 900, 'active' => 0, 'action' => 'Shopware_CronJob_ExampleSynchronizer'], ['pluginID' => self::PLUGIN_ID]);

        $this->synchronize(['name' => 'Example, renamed', 'interval' => 86400, 'disable_on_error' => false]);

        static::assertSame(['name' => 'Example, renamed', 'active' => 0, 'interval' => 900, 'disable_on_error' => 0], $this->storedJob());
    }

    /**
     * A new default cannot be told from a change of the operator, so it applies after a new installation only.
     */
    public function testUpdateKeepsTheIntervalNobodyChanged(): void
    {
        $this->synchronize(['interval' => 3600]);
        $this->synchronize(['interval' => 86400]);
        static::assertSame(3600, $this->storedJob()['interval']);

        $this->connection()->delete('s_crontab', ['pluginID' => self::PLUGIN_ID]);
        $this->synchronize(['interval' => 86400]);
        static::assertSame(86400, $this->storedJob()['interval']);
    }

    /**
     * Another action is another cron job, so nothing of the former one is left.
     */
    public function testRenamedActionIsANewCronjob(): void
    {
        $this->synchronize(['interval' => 3600]);
        $this->connection()->update('s_crontab', ['`interval`' => 900, 'active' => 0, 'action' => 'Shopware_CronJob_ExampleSynchronizer'], ['pluginID' => self::PLUGIN_ID]);

        $this->synchronize(['action' => 'ExampleRenamed', 'interval' => 86400]);

        static::assertSame(['name' => 'Example', 'active' => 1, 'interval' => 86400, 'disable_on_error' => 1], $this->storedJob());
        static::assertSame('ExampleRenamed', $this->connection()->fetchOne('SELECT action FROM s_crontab WHERE pluginID = ?', [self::PLUGIN_ID]));
    }

    /**
     * @param array<string, string|int|bool> $change
     */
    private function synchronize(array $change): void
    {
        $plugin = static::createStub(Plugin::class);
        $plugin->method('getId')->willReturn(self::PLUGIN_ID);

        (new CronjobSynchronizer($this->connection()))->synchronize($plugin, [
            $change + ['name' => 'Example', 'action' => 'ExampleSynchronizer', 'active' => true, 'interval' => 3600, 'disable_on_error' => true],
        ]);
    }

    /**
     * @return array{name: string, active: int, interval: int, disable_on_error: int}
     */
    private function storedJob(): array
    {
        $rows = $this->connection()->fetchAllAssociative('SELECT name, active, `interval`, disable_on_error FROM s_crontab WHERE pluginID = ?', [self::PLUGIN_ID]);
        static::assertCount(1, $rows);

        return [
            'name' => (string) $rows[0]['name'],
            'active' => (int) $rows[0]['active'],
            'interval' => (int) $rows[0]['interval'],
            'disable_on_error' => (int) $rows[0]['disable_on_error'],
        ];
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
