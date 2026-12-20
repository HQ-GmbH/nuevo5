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

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\ImportExport\ArticleImportRuns;
use Nuevo5\AdminApi\ImportExport\ImportTemplates;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Imports articles from a CSV or XLSX file like the new backend (docs/ROADMAP.md, "Import und Export von Artikeln"):
 * the same run with test run and the same checks; the columns are assigned by a template, by --mapping or by their
 * names (names of the fields, as in an export). With --dry-run only the test run; the run stays in the backend
 * ("Artikel importieren") and can be started there.
 */
class ArticleImportCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:article:import')
            ->setDescription('Imports and updates articles from a CSV or XLSX file (test run first; --dry-run stops after it).')
            ->addArgument('file', InputArgument::REQUIRED, 'CSV or XLSX file; the first row names the columns')
            ->addOption('template', null, InputOption::VALUE_REQUIRED, 'ID of an import template (assignment and options)')
            ->addOption('mapping', null, InputOption::VALUE_REQUIRED, 'Assignment "field=Column,field=Column" (default: columns named like the fields)')
            ->addOption('delimiter', null, InputOption::VALUE_REQUIRED, 'CSV separator: ";", ",", "tab" or "|" (default: detected)')
            ->addOption('encoding', null, InputOption::VALUE_REQUIRED, 'CSV character set: UTF-8, Windows-1252 or ISO-8859-15 (default: detected)')
            ->addOption('decimal', null, InputOption::VALUE_REQUIRED, 'Decimal separator of numbers in text cells: "," or "."')
            ->addOption('empty-cells', null, InputOption::VALUE_REQUIRED, '"keep" (default) skips empty cells, "clear" empties the field')
            ->addOption('no-create', null, InputOption::VALUE_NONE, 'Do not create articles for unknown article numbers')
            ->addOption('no-update', null, InputOption::VALUE_NONE, 'Do not change existing articles')
            ->addOption('no-backup', null, InputOption::VALUE_NONE, 'Do not keep the values before the change (no restoring)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only the test run, nothing is saved')
            ->addOption('show', null, InputOption::VALUE_REQUIRED, 'Rows with errors to show', '20');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $runs = $this->container->get(ArticleImportRuns::class);
        $path = (string) $input->getArgument('file');
        if (!is_file($path) || !is_readable($path)) {
            $output->writeln('<error>The file cannot be read.</error>');

            return self::FAILURE;
        }

        try {
            $options = [];
            $mapping = null;
            $template = $input->getOption('template');
            if ($template !== null) {
                $stored = $this->container->get(ImportTemplates::class)->get((int) $template);
                $mapping = $stored['mapping'];
                $options = $stored['options'];
            }
            foreach (['delimiter' => 'delimiter', 'encoding' => 'encoding', 'decimal' => 'decimal', 'empty-cells' => 'emptyCells'] as $option => $key) {
                $value = $input->getOption($option);
                if (\is_string($value)) {
                    $options[$key] = $option === 'delimiter' && $value === 'tab' ? "\t" : $value;
                }
            }
            foreach (['no-create' => 'create', 'no-update' => 'update', 'no-backup' => 'backup'] as $option => $key) {
                if ($input->getOption($option)) {
                    $options[$key] = false;
                }
            }

            $file = $runs->upload($path, basename($path), 'cli', false);
            $csv = array_intersect_key($options, ['delimiter' => true, 'encoding' => true]);
            if ($csv !== [] && $file['format'] === 'csv') {
                $file = $runs->analyze($file['fileId'], 'cli', $csv);
            }
            $options += $file['format'] === 'csv' ? $file['options'] : [];
            if ($file['format'] !== 'csv') {
                unset($options['delimiter'], $options['encoding']);
            }
            $mappingOption = $input->getOption('mapping');
            if (\is_string($mappingOption)) {
                $mapping = [];
                foreach (explode(',', $mappingOption) as $pair) {
                    $parts = explode('=', $pair, 2);
                    if (\count($parts) === 2) {
                        $mapping[trim($parts[0])] = trim($parts[1]);
                    }
                }
            }
            $mapping ??= $file['mapping'];
            $output->writeln(\sprintf('Columns: %s', implode(', ', array_map(static fn (int|string $field, mixed $header): string => $field . ' = ' . (\is_scalar($header) ? (string) $header : ''), array_keys($mapping), $mapping))));

            $runId = $runs->create($file['fileId'], 'cli', $mapping, $options, null, 'Konsole');
            do {
                $runs->check($runId, ArticleImportRuns::MAX_STEP);
                $output->write('.');
                $run = $runs->present($runId, true);
            } while ($run['status'] === 'checking');
            $output->writeln('');
            $output->writeln(\sprintf('Test run of run %d: %s', $runId, self::counts($run['plans'])));
            $this->errors($runs, $runId, 'error', (int) $input->getOption('show'), $output);
            if ($input->getOption('dry-run')) {
                $output->writeln('Dry run: nothing saved. The run can be started in the new backend ("Artikel importieren").');

                return self::SUCCESS;
            }

            do {
                $processed = $runs->execute($runId, ArticleImportRuns::MAX_STEP);
                $output->write('.');
                $run = $runs->present($runId, true);
            } while ($run['status'] === 'open' && $processed > 0);
            $output->writeln('');
            $output->writeln(\sprintf('Import of run %d: %s', $runId, self::counts($run['counts'])));
            $this->errors($runs, $runId, 'failed', (int) $input->getOption('show'), $output);

            return $run['counts']['failed'] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (ProblemException $exception) {
            $problem = $exception->toArray();
            $output->writeln('<error>' . ($problem['detail'] ?? $problem['title'] ?? 'Error') . '</error>');
            foreach (\is_array($problem['errors'] ?? null) ? $problem['errors'] : [] as $error) {
                $output->writeln(\sprintf('  %s: %s', $error['field'] ?? '', $error['code'] ?? ''));
            }

            return self::FAILURE;
        }
    }

    /**
     * @param array<string, int> $counts
     */
    private static function counts(array $counts): string
    {
        return implode(', ', array_map(static fn (string $name, int $count): string => $name . ' ' . $count, array_keys($counts), $counts));
    }

    private function errors(ArticleImportRuns $runs, int $runId, string $filter, int $show, OutputInterface $output): void
    {
        if ($show < 1) {
            return;
        }
        $rows = $runs->rows($runId, $filter, 1)['items'];
        if ($rows === []) {
            return;
        }
        $table = new Table($output);
        $table->setHeaders(['Line', 'Article number', 'Field: reason']);
        foreach (\array_slice($rows, 0, $show) as $row) {
            $table->addRow([$row['line'], $row['number'] ?? '', implode(', ', array_map(static fn (mixed $error): string => \is_array($error) ? ($error['field'] ?? '') . ': ' . ($error['code'] ?? '') : '', $row['errors']))]);
        }
        $table->render();
    }
}
