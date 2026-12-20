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

use Nuevo5\Components\Datev\DatevRuns;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Deletes runs of the DATEV export older than the retention period, as the daily cron job does. Successful final
 * exports are kept. Without --force it only lists them (dry run).
 */
class DatevCleanupCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:datev:cleanup')
            ->setDescription('Deletes old runs of the DATEV export (previews, trial exports, cancelled and failed runs). Dry run without --force.')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Retention period in days instead of the DATEV setting')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Delete the runs (otherwise only list them)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = $input->getOption('days');
        if ($days !== null && (!\is_string($days) || preg_match('/^\d{1,5}$/', $days) !== 1)) {
            $output->writeln('<error>--days must be a whole number of days.</error>');

            return self::INVALID;
        }
        $force = (bool) $input->getOption('force');
        $ids = $this->container->get(DatevRuns::class)->cleanup($days !== null ? (int) $days : null, !$force);
        $output->writeln(\sprintf($force ? '%d run(s) deleted: %s' : '%d run(s) would be deleted (dry run, use --force): %s', \count($ids), implode(', ', $ids)));

        return self::SUCCESS;
    }
}
