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

use Nuevo5\Components\Configurator\ConfiguratorSetCleanup;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists configurator sets that are not public and belong to no article (left behind by deleting articles before
 * 19.12.2026) and removes them with --force. The groups and options stay; afterwards unused ones can be deleted.
 */
class ConfiguratorCleanupCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:configurator:cleanup')
            ->setDescription('Lists configurator sets without article (not public) and removes them with --force.')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Remove the listed sets (without it only a dry run)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $cleanup = $this->container->get(ConfiguratorSetCleanup::class);
        $orphans = $cleanup->findOrphans();

        foreach ($orphans as $orphan) {
            $output->writeln(sprintf('  #%d %s', $orphan['id'], $orphan['name']));
        }

        if (!$input->getOption('force')) {
            $output->writeln(sprintf('%d configurator set(s) without article. Dry run: nothing removed, use --force to remove them.', \count($orphans)));

            return self::SUCCESS;
        }

        $output->writeln(sprintf('%d configurator set(s) without article removed.', $cleanup->removeOrphans()));

        return self::SUCCESS;
    }
}
