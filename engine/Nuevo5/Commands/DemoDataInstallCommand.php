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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\DemoData\DemoDataCatalog;
use Nuevo5\DemoData\DemoDataInstaller;
use Nuevo5\DemoData\DemoDataRemoval;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Installs the neutral nuevo5 demo data (categories, articles with images, manufacturers, a shopping world, a
 * blog post, the theme nuevo5 with the conversion header) or removes them again with --remove. Running the command
 * twice does not create anything twice.
 */
class DemoDataInstallCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:demodata:install')
            ->setDescription('Installs the nuevo5 demo data (or removes them with --remove).')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Removes the data created by this command.')
            ->setHelp(<<<'EOF'
The <info>%command.name%</info> command creates neutral demo data with own images below the main category of
the default shop. English texts are written to a language shop with locale en_GB, if one exists.
Existing demo data is detected and not created twice. The default shop gets the theme nuevo5 with the
conversion header switched on (neutral demo texts); --remove keeps the theme and removes the demo texts.
--remove deletes only what this command has created, you have not changed and nothing else uses. Of these it
deactivates ordered articles. It lists what is left and why.

  <info>php %command.full_path%</info>
  <info>php %command.full_path% --remove</info>

Afterwards run sw:rebuild:seo:index, sw:refresh:search:index and sw:cache:clear.
EOF
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $installer = new DemoDataInstaller(
            $this->container,
            new DemoDataCatalog(),
            static function (string $message) use ($io): void {
                if ($io->isVerbose()) {
                    $io->writeln($message);
                }
            }
        );

        // The lock keeps the steps of a run out, the open run would go on between two commands
        $connection = $this->container->get(Connection::class);
        $lock = MaintenanceKind::lock(MaintenanceKind::DEMO_DATA);
        if (!ShopLock::acquire($connection, $lock)) {
            $io->error('The demo data are being created or removed in the background or by another command at the moment. Nothing has been changed, please try again later.');

            return 1;
        }
        try {
            $run = $this->container->get(MaintenanceRuns::class)->latest(MaintenanceKind::DEMO_DATA, MaintenanceRuns::OPEN);
            if ($run !== null) {
                $io->error('A run in the background that creates or removes the demo data is not finished yet. Nothing has been changed. Wait for it or cancel it in the new backend on the page "Setup".');

                return 1;
            }

            return $this->work($input, $io, $installer);
        } finally {
            ShopLock::release($connection, $lock);
        }
    }

    private function work(InputInterface $input, SymfonyStyle $io, DemoDataInstaller $installer): int
    {
        if ($input->getOption('remove')) {
            $unknown = $installer->hasUnknownData();
            $stats = $installer->remove();
            $this->printStats($io, $stats);
            $this->printKept($io, $installer);
            if ($stats === [] && $unknown) {
                $io->warning('The shop has demo articles without a record of their origin. Nothing has been deleted, please delete them yourself.');
            } else {
                $io->success($stats === [] ? 'No nuevo5 demo data found.' : 'nuevo5 demo data removed.');
            }

            return 0;
        }

        $stats = $installer->install();
        $this->printStats($io, $stats);
        $io->success(sprintf(
            '%s %d of %d demo articles are installed.',
            $stats === [] ? 'Nothing to do.' : 'nuevo5 demo data installed.',
            $installer->countInstalledArticles(),
            \count((new DemoDataCatalog())->getArticles())
        ));
        $io->note('Run sw:rebuild:seo:index, sw:refresh:search:index and sw:cache:clear to show the data in the storefront.');

        return 0;
    }

    private function printKept(SymfonyStyle $io, DemoDataInstaller $installer): void
    {
        $rows = [];
        foreach ($installer->kept() as $kept) {
            $reasons = array_map(static fn (array $reason): string => match ($reason['type']) {
                DemoDataRemoval::CHANGED => 'changed by you',
                DemoDataRemoval::ORDERED => 'ordered, now inactive',
                default => 'used by: ' . ($reason['label'] ?? $reason['type']),
            }, $kept['reasons']);
            $rows[] = [$kept['type'], $kept['name'], implode(', ', $reasons)];
        }
        if ($rows !== []) {
            $io->section('Kept');
            $io->table(['Type', 'Name', 'Reason'], $rows);
        }
    }

    /**
     * @param array<string, int> $stats
     */
    private function printStats(SymfonyStyle $io, array $stats): void
    {
        if ($stats === []) {
            return;
        }
        $rows = [];
        foreach ($stats as $type => $count) {
            $rows[] = [$type, $count];
        }
        $io->table(['Type', 'Count'], $rows);
    }
}
