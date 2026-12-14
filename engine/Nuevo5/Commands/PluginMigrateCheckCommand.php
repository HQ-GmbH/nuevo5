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

use Nuevo5\PluginMigration\Report\JsonRenderer;
use Nuevo5\PluginMigration\Report\TextRenderer;
use Nuevo5\PluginMigration\Rule\Outcome;
use Nuevo5\PluginMigration\Scanner\PluginScanner;
use RuntimeException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * nuevo5:plugin:migrate:check – reports what a Shopware 5 plugin needs to run under nuevo5. Reads only.
 */
class PluginMigrateCheckCommand extends AbstractPluginMigrationCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:plugin:migrate:check')
            ->setDescription('Checks a Shopware 5 plugin (directory or ZIP file) for changes needed under nuevo5.')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Prints the report as JSON.');
        $this->configureSource();
        $this->setHelp(<<<'HELP'
The <info>%command.name%</info> command reads a plugin and reports every finding as "geht", "geht nach Anpassung"
or "blockiert", with file, line, hint and a link to docs/handbuch/STICHPUNKTE.md. The plugin code is never executed.
A ZIP file is extracted into var/plugin-migration/ (checked for unsafe paths, links and size) and removed afterwards.
Plugins without a recognised open-source licence need the written consent of their vendor (--vendor-consent).

  <info>php %command.full_path% custom/plugins/MyPlugin</info>
  <info>php %command.full_path% MyPlugin.zip --json</info>

Exit code: 0 nothing blocked, 1 at least one blocking finding, 2 not checked (consent missing, unreadable archive).
HELP
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = (bool) $input->getOption('json');
        try {
            $source = $this->openSource($input);
        } catch (RuntimeException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return self::EXIT_NOT_POSSIBLE;
        }

        try {
            $report = PluginScanner::createDefault()->scan($source->root);
            if (!$this->checkConsent($input, $output, $report->plugin, $json)) {
                return self::EXIT_NOT_POSSIBLE;
            }
            $output->write($json ? (new JsonRenderer())->render($report) : (new TextRenderer())->render($report), false, OutputInterface::OUTPUT_RAW);

            return $report->outcome() === Outcome::BLOCKED ? self::EXIT_BLOCKED : self::EXIT_OK;
        } finally {
            $source->close();
        }
    }
}
