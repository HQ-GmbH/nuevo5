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

use Nuevo5\AdminApi\Article\MassEditRunCleaner;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Deletes runs of the mass editing (C3c12) older than the retention period, as the daily cron job does. Without
 * --force it only lists them (dry run).
 */
class MassEditCleanupCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:mass-edit:cleanup')
            ->setDescription('Deletes runs of the article mass editing (with their backups) older than the retention period. Dry run without --force.')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Retention period in days instead of the basic setting "' . MassEditRunCleaner::CONFIG . '" (0 = delete nothing)')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Delete the runs (otherwise only list them)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $cleaner = $this->container->get(MassEditRunCleaner::class);
        $option = $input->getOption('days');
        if ($option === null) {
            $days = $cleaner->retentionDays();
        } elseif (\is_string($option) && preg_match('/^\d{1,9}$/', $option) === 1) {
            $days = min((int) $option, MassEditRunCleaner::MAX_DAYS);
        } else {
            $output->writeln('<error>--days must be a whole number of days (0 or more).</error>');

            return self::INVALID;
        }

        if ($days === 0) {
            $output->writeln('Deleting old runs is off (retention period 0 days).');

            return self::SUCCESS;
        }

        if (!$input->getOption('force')) {
            $runs = $cleaner->candidates($days);
            $table = new Table($output);
            $table->setHeaders(['ID', 'Status', 'User', 'Created', 'Finished', 'Rows', 'Busy']);
            foreach ($runs as $run) {
                $table->addRow([$run['id'], $run['status'], $run['userName'], $run['createdAt'], $run['finishedAt'] ?? '-', $run['total'], $run['busy'] ? 'yes' : '']);
            }
            $table->render();
            $output->writeln(\sprintf('%d run(s) older than %d days would be deleted (dry run, use --force to delete).', \count($runs), $days));

            return self::SUCCESS;
        }

        $result = $cleaner->cleanup($days);
        $output->writeln(\sprintf(
            '%d run(s) older than %d days deleted, %d busy (left for the next time), %d changed meanwhile (kept).',
            $result['deleted'],
            $days,
            $result['busy'],
            $result['skipped']
        ));

        return self::SUCCESS;
    }
}
