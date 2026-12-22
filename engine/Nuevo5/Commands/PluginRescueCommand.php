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

use Nuevo5\AdminApi\Plugin\PluginRescue;
use RuntimeException;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * nuevo5:plugin:rescue – switches plugins off without running their code (docs/backend/plugin-management.md).
 */
class PluginRescueCommand extends ShopwareCommand
{
    /**
     * bin/console starts the shop without third-party plugins for this command.
     */
    public const NAME = 'nuevo5:plugin:rescue';

    protected function configure(): void
    {
        $this
            ->setName(self::NAME)
            ->setDescription('Switches off plugins that stop the shop, without running their code.')
            ->addArgument('plugin', InputArgument::OPTIONAL, 'Technical name of the plugin; without it the plugins are listed.')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Switches off all third-party plugins and remembers them (safe mode).')
            ->addOption('withdraw', null, InputOption::VALUE_NONE, 'Also takes the files of the plugin out of the plugin directory, or puts the files back that the last upload replaced.')
            ->setHelp(<<<'HELP'
The <info>%command.name%</info> command works even if a plugin ends every request of the shop with an error.

  <info>php %command.full_path%</info>                        lists the plugins, the last changed first
  <info>php %command.full_path% MyPlugin</info>               switches one plugin off
  <info>php %command.full_path% MyPlugin --withdraw</info>    if that is not enough: also moves its files away
  <info>php %command.full_path% --all</info>                  safe mode; the backend switches the plugins on again
HELP
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rescue = $this->container->get(PluginRescue::class);
        $name = $input->getArgument('plugin');

        if ($input->getOption('all')) {
            $names = $rescue->deactivateAll();
            $io->success($names === [] ? 'No third-party plugin was active.' : 'Switched off: ' . implode(', ', $names));

            return self::SUCCESS;
        }
        if (!\is_string($name)) {
            $io->table(['Plugin', 'Version', 'Active', 'Last change'], array_map(static fn (array $plugin): array => [
                $plugin['name'], $plugin['version'] ?? '-', $plugin['active'] ? 'yes' : 'no', $plugin['changedAt'] ?? '-',
            ], $rescue->plugins()));

            return self::SUCCESS;
        }

        $plugin = $rescue->find($name);
        if ($plugin === null) {
            $io->error(sprintf('There is no third-party plugin "%s".', $name));

            return self::FAILURE;
        }
        try {
            $result = 'switched off';
            if ($input->getOption('withdraw')) {
                $result .= $rescue->withdraw($plugin, $name) === 'restored' ? ', previous files are back' : ', files moved to var/plugin-management/withdrawn';
            } else {
                $rescue->deactivate($plugin);
            }
        } catch (RuntimeException $exception) {
            $io->error($exception->getMessage());

            return self::FAILURE;
        }
        $io->success($name . ': ' . $result);

        return self::SUCCESS;
    }
}
