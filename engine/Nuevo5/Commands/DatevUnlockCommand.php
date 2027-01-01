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

use Nuevo5\Components\Datev\DatevLock;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Datev\DatevStatus;
use Nuevo5\Components\Datev\LogMessage;
use RuntimeException;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists the final DATEV exports or lifts the lock of one (with a reason, logged). The documents are then exported
 * again, but still cannot be changed; the tax adviser has to be told.
 */
class DatevUnlockCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:datev:unlock')
            ->setDescription('Lists the final DATEV exports, or reverses one so that its documents are exported again (--reason required).')
            ->addArgument('export', InputArgument::OPTIONAL, 'Number of the final export')
            ->addOption('reason', null, InputOption::VALUE_REQUIRED, 'Reason (logged)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $export = $input->getArgument('export');
        if ($export === null) {
            $table = new Table($output);
            $table->setHeaders(['No.', 'Period', 'Created', 'User', 'Documents', 'Valid', 'File', 'Reversed']);
            foreach ($this->container->get(DatevStatus::class)->exports(100) as $row) {
                $table->addRow([$row['id'], $row['from'] . ' – ' . $row['to'], $row['createdAt'], $row['userName'], $row['documents'], $row['lockedDocuments'], $row['fileName'], $row['unlockedAt'] ?? '']);
            }
            $table->render();

            return self::SUCCESS;
        }
        $reason = trim((string) $input->getOption('reason'));
        if (!\is_string($export) || preg_match('/^\d+$/', $export) !== 1 || $reason === '') {
            $output->writeln('<error>Give the number of the export and --reason.</error>');

            return self::INVALID;
        }
        try {
            $count = $this->container->get(DatevLock::class)->unlock((int) $export, LogMessage::USER_CONSOLE, $reason, $this->container->get(DatevSettingsStore::class));
        } catch (RuntimeException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return self::FAILURE;
        }
        $output->writeln(\sprintf('Export reversed: %d documents are exported again.', $count));

        return self::SUCCESS;
    }
}
