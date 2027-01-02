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

namespace Nuevo5\Commands;

use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Console worker of the background processing ({@see BackgroundRuns}): continues mass editing, imports and exports
 * in a loop, for operators who run it with Supervisor or systemd instead of (or besides) the cron job. It ends after
 * the runtime, above the memory limit or when the clocks change (the service manager starts it again), on
 * SIGTERM/SIGINT after the current step, and with exit code 1 after a database error (the entity manager is closed then).
 */
class BackgroundRunsWorkCommand extends ShopwareCommand
{
    private bool $signalled = false;

    protected function configure(): void
    {
        $this
            ->setName('nuevo5:runs:work')
            ->setDescription('Continues mass editing, imports, exports and webhooks in the background (worker for Supervisor or systemd).')
            ->addOption('once', null, InputOption::VALUE_NONE, 'One pass like the cron job, then end')
            ->addOption('time', null, InputOption::VALUE_REQUIRED, 'Seconds per pass', '30')
            ->addOption('max-runtime', null, InputOption::VALUE_REQUIRED, 'End after this many seconds (0 = never)', '3600')
            ->addOption('memory-limit', null, InputOption::VALUE_REQUIRED, 'End above this memory use in MB', '256')
            ->addOption('sleep', null, InputOption::VALUE_REQUIRED, 'Seconds to wait when there is nothing to do', '5');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $time = self::number($input->getOption('time'), 1, 3600);
        $maxRuntime = self::number($input->getOption('max-runtime'), 0, 604800);
        $memoryLimit = self::number($input->getOption('memory-limit'), 32, 65536);
        $sleep = self::number($input->getOption('sleep'), 1, 300);
        if ($time === null || $maxRuntime === null || $memoryLimit === null || $sleep === null) {
            $output->writeln('<error>--time, --max-runtime, --memory-limit and --sleep must be whole numbers in range.</error>');

            return self::INVALID;
        }
        $memoryLimit *= 1024 * 1024;
        if (\function_exists('pcntl_async_signals') && \function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, function (): void { $this->signalled = true; });
            pcntl_signal(SIGINT, function (): void { $this->signalled = true; });
        }

        $worker = $this->container->get(BackgroundRuns::class);
        $started = time();
        $offset = date('P');
        $stop = function () use ($started, $offset, $maxRuntime, $memoryLimit): ?string {
            if ($this->signalled) {
                return 'signal';
            }
            // The database may only know the offset of the start ({@see \Nuevo5\Components\Dbal\SessionTimeZone})
            if (date('P') !== $offset) {
                return 'daylight saving time';
            }
            if ($maxRuntime > 0 && time() - $started >= $maxRuntime) {
                return 'runtime';
            }

            return memory_get_usage(true) >= $memoryLimit ? 'memory' : null;
        };

        while (true) {
            $result = $worker->work($time, BackgroundRuns::VIA_CONSOLE, $stop);
            if ($result['busy']) {
                $output->writeln('Another worker is working.', OutputInterface::VERBOSITY_VERBOSE);
            } elseif ($result['rows'] > 0 || $output->isVerbose()) {
                $output->writeln(\sprintf('%s: %d rows of %d runs.', date('Y-m-d H:i:s'), $result['rows'], $result['runs']));
            }
            if ($result['stopped'] === 'entity_manager_closed') {
                $output->writeln('<error>Database error: the worker ends and continues when started again.</error>');

                return self::FAILURE;
            }
            $reason = $result['stopped'] ?? $stop();
            if ($reason !== null || $input->getOption('once')) {
                if ($reason !== null) {
                    $output->writeln('End: ' . $reason, OutputInterface::VERBOSITY_VERBOSE);
                }

                return self::SUCCESS;
            }
            if ($result['rows'] === 0) {
                for ($waited = 0; $waited < $sleep && !$this->signalled; ++$waited) {
                    sleep(1);
                }
            }
        }
    }

    private static function number(mixed $value, int $min, int $max): ?int
    {
        if (!\is_string($value) || preg_match('/^\d{1,9}$/', $value) !== 1) {
            return null;
        }
        $number = (int) $value;

        return $number >= $min && $number <= $max ? $number : null;
    }
}
