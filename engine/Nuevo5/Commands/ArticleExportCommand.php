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
use Nuevo5\AdminApi\ImportExport\ArticleExportRuns;
use Nuevo5\AdminApi\ImportExport\TableReader;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Exports articles to a CSV or XLSX file like the new backend (docs/ROADMAP.md, "Import und Export von Artikeln"):
 * all variants (or only main variants) with the fields of the import, at most as many rows as the basic setting
 * "nuevo5ArticleExportMaxRows" allows.
 */
class ArticleExportCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:article:export')
            ->setDescription('Exports articles (variants) with the fields of the import to a CSV or XLSX file.')
            ->addArgument('file', InputArgument::REQUIRED, 'Target file (.csv or .xlsx); an existing file is replaced')
            ->addOption('fields', null, InputOption::VALUE_REQUIRED, 'Fields separated by commas (default: all without free text fields)')
            ->addOption('main-only', null, InputOption::VALUE_NONE, 'Only main variants')
            ->addOption('delimiter', null, InputOption::VALUE_REQUIRED, 'CSV separator: ";", ",", "tab" or "|"', ';')
            ->addOption('encoding', null, InputOption::VALUE_REQUIRED, 'CSV character set: UTF-8, Windows-1252 or ISO-8859-15', 'UTF-8')
            ->addOption('decimal', null, InputOption::VALUE_REQUIRED, 'Decimal separator: "," or "."', ',');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $target = (string) $input->getArgument('file');
        $format = TableReader::formatOf($target);
        if ($format === null) {
            $output->writeln('<error>The file name must end with .csv or .xlsx.</error>');

            return self::INVALID;
        }
        $delimiter = (string) $input->getOption('delimiter');
        $options = ['format' => $format, 'delimiter' => $delimiter === 'tab' ? "\t" : $delimiter, 'encoding' => (string) $input->getOption('encoding'), 'decimal' => (string) $input->getOption('decimal')];
        $fields = $input->getOption('fields');
        $fields = \is_string($fields) ? array_values(array_filter(array_map('trim', explode(',', $fields)), static fn (string $name): bool => $name !== '')) : null;

        $runs = $this->container->get(ArticleExportRuns::class);
        try {
            $mainOnly = (bool) $input->getOption('main-only');
            $runId = $runs->create(null, $mainOnly, null, ['all' => true, 'mainVariantsOnly' => $mainOnly], $fields, $options, null, 'Konsole');
            do {
                $runs->step($runId, ArticleExportRuns::MAX_STEP);
                $output->write('.');
            } while ($runs->present($runId)['status'] === 'open');
            $output->writeln('');
            $file = $runs->file($runId);
        } catch (ProblemException $exception) {
            $problem = $exception->toArray();
            $output->writeln('<error>' . ($problem['detail'] ?? $problem['title'] ?? 'Error') . '</error>');
            foreach (\is_array($problem['errors'] ?? null) ? $problem['errors'] : [] as $error) {
                $output->writeln(\sprintf('  %s: %s', $error['field'] ?? '', $error['code'] ?? ''));
            }

            return self::FAILURE;
        }
        if (!@copy($file['path'], $target)) {
            $output->writeln('<error>The target file cannot be written.</error>');

            return self::FAILURE;
        }
        $run = $runs->present($runId);
        $output->writeln(\sprintf('%d rows written to %s (run %d).', $run['done'], $target, $runId));

        return self::SUCCESS;
    }
}
