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

use Nuevo5\Components\Datev\DatevStatus;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Status of the DATEV export: missing settings and accounts, OSS threshold (section 3c (4) UStG), open runs, last
 * final export. Exit code 2 when the OSS threshold is reached or the warning level is exceeded (for monitoring).
 */
class DatevStatusCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:datev:status')
            ->setDescription('Status of the DATEV export and of the OSS threshold.')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $status = $this->container->get(DatevStatus::class)->status();
        $oss = $status['oss'];
        if ($input->getOption('json')) {
            $output->writeln((string) json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $output->writeln(\sprintf('DATEV export: %s, chart %s', $status['active'] ? 'on' : 'off', $status['chart'] !== '' ? $status['chart'] : '-'));
            $output->writeln('Missing settings: ' . ($status['missingSettings'] !== [] ? implode(', ', $status['missingSettings']) : 'none'));
            $output->writeln('Missing accounts: ' . ($status['missingAccounts'] !== [] ? implode(', ', $status['missingAccounts']) : 'none'));
            $output->writeln(\sprintf('Open runs: %d', $status['openRuns']));
            $last = $status['lastExport'];
            $output->writeln($last !== null ? \sprintf('Last final export: no. %d, %s to %s, %d documents', $last['id'], $last['from'], $last['to'], $last['documents']) : 'Last final export: none');
            $output->writeln(\sprintf(
                'OSS threshold (%s): %s; %d: %s EUR (%.1f %% of %s EUR, warning at %d %%), %d: %s EUR',
                $oss['source'],
                $oss['status'],
                $oss['year'],
                number_format($oss['currentYearCents'] / 100, 2, ',', '.'),
                $oss['percent'],
                number_format($oss['thresholdEuro'], 0, ',', '.'),
                $oss['warnPercent'],
                $oss['year'] - 1,
                number_format($oss['previousYearCents'] / 100, 2, ',', '.')
            ));
            foreach ($oss['countries'] as $country) {
                $output->writeln(\sprintf('  %s: %s EUR%s', $country['country'], number_format($country['cents'] / 100, 2, ',', '.'), $country['taxRules'] ? '' : ' (no tax rule in the shop)'));
            }
        }

        return $oss['status'] === 'ok' ? self::SUCCESS : 2;
    }
}
