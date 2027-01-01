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

use Nuevo5\AdminApi\PluginMigration\PluginMigrationRuns;
use Nuevo5\AdminApi\Runs\BackgroundRunHandler;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\BackgroundRunsCronSubscriber;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\Components\Cron\CronjobRuns;
use Nuevo5\PluginMigration\Job\MigrationJobs;
use Nuevo5\PluginSdk\Internal\OriginStack;
use Psr\Log\NullLogger;
use Shopware\Tests\Functional\KernelStorage;

require __DIR__ . '/../../bootstrap.php';

/*
 * One call of the cron with only the background processing, for BackgroundRunsAbortTest. Arguments: "memory" (the work on
 * a plugin needs more memory than allowed), "kill" (the process is killed in a step) or "work"; directory of the uploads.
 */
[, $case, $directory] = $_SERVER['argv'];
$container = KernelStorage::receive()->getContainer();
$connection = $container->get('dbal_connection');
$kill = new class() implements BackgroundRunHandler {
    public function runType(): string
    {
        return 'n5_kill';
    }

    public function workingStatuses(): array
    {
        return ['open'];
    }

    public function workStep(int $runId, string $status): int
    {
        posix_kill((int) getmypid(), 9);

        return 1;
    }
};
$plugins = new PluginMigrationRuns($connection, new MigrationJobs($directory), new RunUsers($container, $connection, $container->get('models'), $container->get(OriginStack::class)), new NullLogger());
$worker = new BackgroundRuns($connection, $container->get('models'), $case === 'kill' ? [$kill] : [$plugins], new NullLogger());
$events = new Enlight_Event_EventManager();
$events->addListener(BackgroundRunsCronSubscriber::EVENT, static function () use ($worker, $case): array {
    echo "started\n";
    if ($case === 'memory') {
        ini_set('memory_limit', (string) (memory_get_usage(true) + 2 * 1024 * 1024));
    }

    return $worker->work(30, BackgroundRuns::VIA_CRON);
});
$manager = new Enlight_Components_Cron_Manager(new Enlight_Components_Cron_Adapter_DBAL($connection), $events);
// Without running the other due jobs, which the manager then names again and again
for ($i = 0; $i < 500 && ($job = $manager->getNextJob()) !== null; ++$i) {
    if (\in_array($job->getAction(), CronjobRuns::REPEATABLE, true)) {
        $manager->runJob($job);
        echo "ended\n";
        break;
    }
}
