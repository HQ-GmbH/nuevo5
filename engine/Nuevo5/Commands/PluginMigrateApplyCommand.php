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

use Nuevo5\PluginMigration\Fix\PluginFixer;
use Nuevo5\PluginMigration\Migration\PluginWriter;
use Nuevo5\PluginMigration\Rule\Outcome;
use Nuevo5\PluginMigration\Scanner\PluginScanner;
use RuntimeException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * nuevo5:plugin:migrate:apply – shows the automatic changes as diff and, with --output, writes an adapted copy of
 * the plugin into a new directory. The original is never changed.
 */
class PluginMigrateApplyCommand extends AbstractPluginMigrationCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:plugin:migrate:apply')
            ->setDescription('Shows the automatic changes for nuevo5 as diff; with --output writes an adapted copy of the plugin.')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'New directory for the adapted copy (must not exist). Without it only the diff is shown.');
        $this->configureSource();
        $this->setHelp(<<<'HELP'
The <info>%command.name%</info> command applies the automatic changes of the plugin migration rules ("geht nach
Anpassung") and prints them as unified diff. Without <comment>--output</comment> nothing is written (preview).
With <comment>--output</comment> the plugin is copied into the new directory and the changed files are replaced
there; the original stays unchanged. Findings that are not changed automatically are listed afterwards.

  <info>php %command.full_path% custom/plugins/MyPlugin</info>
  <info>php %command.full_path% MyPlugin.zip --output=/path/to/adapted</info>

Exit code: 0 nothing blocked after the changes, 1 blocking findings remain, 2 nothing done (consent missing,
unreadable archive, output directory exists).
HELP
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $source = $this->openSource($input);
        } catch (RuntimeException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return self::EXIT_NOT_POSSIBLE;
        }

        try {
            $scanner = PluginScanner::createDefault();
            $report = $scanner->scan($source->root);
            if (!$this->checkConsent($input, $output, $report->plugin, false)) {
                return self::EXIT_NOT_POSSIBLE;
            }
            $patches = PluginFixer::createDefault()->fix($report, $source->root);
            foreach ($patches as $patch) {
                $output->write($patch->diff(), false, OutputInterface::OUTPUT_RAW);
            }

            $target = $input->getOption('output');
            $after = null;
            if (\is_string($target) && $target !== '') {
                try {
                    $written = (new PluginWriter())->write($source->root, $target, $patches);
                } catch (RuntimeException $exception) {
                    $output->writeln('<error>' . $exception->getMessage() . '</error>');

                    return self::EXIT_NOT_POSSIBLE;
                }
                $after = $scanner->scan($written);
                $output->writeln(sprintf('%d Datei(en) geändert, angepasste Kopie: %s', \count($patches), $written), OutputInterface::OUTPUT_RAW);
            } else {
                $output->writeln(sprintf('Vorschau: %d Datei(en) würden geändert. Zum Schreiben --output=<neues Verzeichnis> angeben.', \count($patches)), OutputInterface::OUTPUT_RAW);
            }

            $remaining = $after ?? $report;
            $open = array_filter(
                $remaining->findings,
                static fn ($finding): bool => $finding->outcome() !== Outcome::WORKS && ($after !== null || !$finding->rule->isFixable())
            );
            if ($open !== []) {
                $output->writeln('Nicht automatisch angepasst:');
                foreach ($open as $finding) {
                    $output->writeln(sprintf('  %s:%d [%s] %s', $finding->file, $finding->line, $finding->outcome()->label(), $finding->message()), OutputInterface::OUTPUT_RAW);
                }
            }

            return $remaining->outcome() === Outcome::BLOCKED ? self::EXIT_BLOCKED : self::EXIT_OK;
        } finally {
            $source->close();
        }
    }
}
