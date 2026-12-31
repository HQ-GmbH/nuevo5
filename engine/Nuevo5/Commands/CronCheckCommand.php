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

use DateTimeImmutable;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlert;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlertSettings;
use Nuevo5\AdminApi\SystemCheck\Cron\CronWatch;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Tells whether the cron jobs run, independently of them. Meant for a crontab line of its own: with "--notify" it sends
 * the warning of the module "System check", without it only prints. Exit code 1 if there is a problem, 2 if the state
 * could not be read, so that a monitoring can use it as well.
 */
class CronCheckCommand extends ShopwareCommand
{
    public const EXIT_PROBLEM = 1;
    public const EXIT_UNKNOWN = 2;

    protected function configure(): void
    {
        $this
            ->setName('nuevo5:cron:check')
            ->setDescription('Checks whether the cron jobs of the shop run. Prints problems only; exit code 1 if there are any, 2 if it could not be checked.')
            ->addOption('notify', null, InputOption::VALUE_NONE, 'Send the e-mail warning if it is switched on in the backend.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            // An important command (Application) runs without the commands of the plugins, but some services need the
            // basic plugins of the shop
            $this->container->get('plugins');
            if ($input->getOption('notify')) {
                $result = $this->container->get(CronAlert::class)->run(CronAlert::VIA_CONSOLE);
                $problems = $result['problems'];
                if ($result['mail'] !== null) {
                    $output->writeln(match ($result['mail']) {
                        'failed' => 'The warning could not be sent, see the log of the shop.',
                        'resolved' => 'Mail sent: the problems are over.',
                        default => 'Warning sent.',
                    });
                }
            } else {
                $threshold = $this->container->get(CronAlertSettings::class)->read()['thresholdMinutes'];
                $problems = $this->container->get(CronWatch::class)->read($threshold, new DateTimeImmutable())['problems'];
            }
        } catch (Throwable $exception) {
            $output->writeln('The state of the cron jobs could not be read: ' . $exception->getMessage());

            return self::EXIT_UNKNOWN;
        }
        foreach ($problems as $problem) {
            $output->writeln(match ($problem['type']) {
                CronWatch::CRON => \sprintf('No cron job starts any more. Last start: %s, overdue: %d', $problem['since'] ?? 'never', $problem['count']),
                CronWatch::NOT_SET_UP => 'The cron jobs are not set up yet: the server has never called them.',
                CronWatch::LONG => \sprintf('Cron job %d "%s" has been working since %s', $problem['jobId'], $problem['jobName']['en'] ?? '', $problem['since']),
                CronWatch::STARVING => \sprintf('%d cron job(s) never get their turn, the oldest is due since %s', $problem['count'], $problem['since']),
                CronWatch::STUCK => \sprintf('Cron job %d "%s" was interrupted and does not start again', $problem['jobId'], $problem['jobName']['en'] ?? ''),
                CronWatch::DISABLED => \sprintf('Cron job %d "%s" was switched off after an error', $problem['jobId'], $problem['jobName']['en'] ?? ''),
                CronWatch::FAILED => \sprintf('Cron job %d "%s" ended with an error', $problem['jobId'], $problem['jobName']['en'] ?? ''),
                default => \sprintf('The background processing has stopped (%s)', $problem['detail']),
            });
        }
        if ($problems === [] && $output->isVerbose()) {
            $output->writeln('The cron jobs run.');
        }

        return $problems === [] ? self::SUCCESS : self::EXIT_PROBLEM;
    }
}
