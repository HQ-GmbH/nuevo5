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

use DateTimeImmutable;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\Components\Datev\DatevException;
use Nuevo5\Components\Datev\DatevRuns;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Datev\ExportDetails;
use Nuevo5\Components\Datev\LogMessage;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * DATEV export of a period on the console: preview, trial export or final export (--final). The run is handed to the
 * common background processing like the runs of the backend; the command then works on it with the common worker
 * ({@see BackgroundRuns}, as "nuevo5:runs:work" does) until it is finished, without a time limit. While another
 * worker works (cron job, "nuevo5:runs:work"), it waits for it. --no-wait only creates the run. Shows progress and
 * memory; --copy-to copies the files of the run.
 */
class DatevExportCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:datev:export')
            ->setDescription('DATEV export of a period: preview (--preview), trial export (default) or final export (--final).')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'First day (YYYY-MM-DD)')
            ->addOption('to', null, InputOption::VALUE_REQUIRED, 'Last day (YYYY-MM-DD)')
            ->addOption('month', null, InputOption::VALUE_REQUIRED, 'Month instead of --from/--to (YYYY-MM)')
            ->addOption('preview', null, InputOption::VALUE_NONE, 'Only check and total the bookings, no files')
            ->addOption('final', null, InputOption::VALUE_NONE, 'Final export: marks the documents as handed over after the last step')
            ->addOption('pdfs', null, InputOption::VALUE_REQUIRED, 'PDFs as DATEV document package, separate e-invoices (XML) in their own ZIP file (1/0, default from the settings)')
            ->addOption('debtors', null, InputOption::VALUE_REQUIRED, 'Customer master data in the DATEV format "Debitoren/Kreditoren" (1/0, default from the settings)')
            ->addOption('no-wait', null, InputOption::VALUE_NONE, 'Only create the run; the background worker (cron job or nuevo5:runs:work) finishes it')
            ->addOption('copy-to', null, InputOption::VALUE_REQUIRED, 'Directory to copy the files of the run into')
            ->addOption('show-errors', null, InputOption::VALUE_NONE, 'List documents with errors and warnings');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        set_time_limit(0);
        $runs = $this->container->get(DatevRuns::class);
        $settings = $this->container->get(DatevSettingsStore::class)->load();

        $period = self::period($input);
        if ($period === null) {
            $output->writeln('<error>Give --month YYYY-MM or --from and --to as YYYY-MM-DD.</error>');

            return self::INVALID;
        }
        if ($input->getOption('preview') && $input->getOption('final')) {
            $output->writeln('<error>--preview and --final exclude each other.</error>');

            return self::INVALID;
        }
        $kind = $input->getOption('final') ? DatevRuns::KIND_FINAL : ($input->getOption('preview') ? DatevRuns::KIND_PREVIEW : DatevRuns::KIND_TRIAL);
        $pdfs = self::flag($input->getOption('pdfs'), $settings->includePdfs);
        $debtors = self::flag($input->getOption('debtors'), $settings->includeDebtors);

        try {
            $runId = $runs->create($kind, $period[0], $period[1], $pdfs, $debtors, null, LogMessage::USER_CONSOLE, null, true);
            $run = $runs->run($runId);
            $output->writeln(\sprintf('Run %d (%s), %s to %s: %d documents.', $runId, $kind, $period[0]->format('Y-m-d'), $period[1]->format('Y-m-d'), (int) $run['total']));
            if ($input->getOption('no-wait')) {
                $output->writeln('Handed to the background processing (cron job "Nuevo5BackgroundRuns" or nuevo5:runs:work).');

                return self::SUCCESS;
            }
            $started = microtime(true);
            memory_reset_peak_usage();
            $worker = $this->container->get(BackgroundRuns::class);
            while (($run = $runs->run($runId))['status'] === 'open') {
                if ((int) $run['background'] !== 1) {
                    $output->writeln(\sprintf('<error>The background processing stopped the run: %s.</error>', (string) ($run['background_error'] ?? 'paused')));

                    return self::FAILURE;
                }
                if ($worker->work(5.0, BackgroundRuns::VIA_CONSOLE)['busy']) {
                    // Another worker works on the runs; wait for it
                    usleep(1_000_000);
                }
                $run = $runs->run($runId);
                if ($output->isVerbose()) {
                    $output->writeln(\sprintf('  %d/%d, memory %.1f MB (peak %.1f MB)', (int) $run['processed'], (int) $run['total'], memory_get_usage() / 1048576, memory_get_peak_usage() / 1048576));
                }
            }
        } catch (DatevException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return self::FAILURE;
        }

        $present = $runs->present($runs->run($runId));
        $summary = $present['summary'];
        $output->writeln(\sprintf(
            'Status %s: %d ok, %d with warnings, %d with errors; %d bookings (one per position). %.1f s, peak memory %.1f MB.',
            $present['status'],
            $summary['states']['ok'] ?? 0,
            $summary['states']['warning'] ?? 0,
            $summary['states']['error'] ?? 0,
            $summary['bookings'],
            microtime(true) - $started,
            memory_get_peak_usage() / 1048576
        ));
        $zero = $summary['zeroPositions'];
        if ($zero['count'] > 0) {
            $output->writeln(\sprintf('<comment>Positions of 0.00, not booked: %d%s</comment>', $zero['count'], $zero['count'] > \count($zero['list']) ? ' (the first ' . \count($zero['list']) . ':)' : ''));
            foreach ($zero['list'] as $position) {
                $output->writeln(OutputFormatter::escape(\sprintf('  %s %s, position %d: %s %s', $position['type'], $position['number'], $position['position'], $position['code'], $position['name'])));
            }
        }
        foreach ($summary['gaps'] as $gap) {
            $output->writeln(\sprintf('<comment>Gap in the numbers (%s): %d to %d</comment>', $gap['type'], $gap['from'], $gap['to']));
        }
        if ($summary['eInvoices']['files'] > 0 || $summary['eInvoices']['missing'] > 0) {
            $output->writeln(\sprintf('E-invoices as XML files of their own: %d, missing: %d', $summary['eInvoices']['files'], $summary['eInvoices']['missing']));
        }
        if ($present['message'] !== null) {
            $output->writeln('<comment>' . $present['message'] . '</comment>');
        }
        $table = new Table($output);
        $table->setHeaders(['Account', 'BU', 'Case', 'Rate', 'Debit', 'Credit', 'Bookings']);
        foreach ($summary['accounts'] as $account) {
            $table->addRow([$account['account'], $account['taxKey'], $account['case'], $account['rate'], self::euro($account['debitCents']), self::euro($account['creditCents']), $account['count']]);
        }
        $table->render();

        if ($input->getOption('show-errors')) {
            for ($page = 1;; ++$page) {
                $items = $runs->items($runId, [DatevRuns::STATE_ERROR, DatevRuns::STATE_WARNING], $page, 200);
                foreach ($items['items'] as $item) {
                    foreach ($item['errors'] as $message) {
                        $output->writeln(\sprintf('<error>%s %s: %s</error>', $item['type'] ?? '?', $item['number'], $message));
                    }
                    foreach ($item['warnings'] as $message) {
                        $output->writeln(\sprintf('<comment>%s %s: %s</comment>', $item['type'] ?? '?', $item['number'], $message));
                    }
                }
                if ($page * 200 >= $items['total']) {
                    break;
                }
            }
        }

        foreach ($present['files'] as $file) {
            $output->writeln(\sprintf('File %s: %s (%d bytes, SHA-256 %s)', $file['key'], $file['name'], $file['size'], $file['sha256']));
        }
        $copyTo = $input->getOption('copy-to');
        if (\is_string($copyTo) && $copyTo !== '') {
            if (!is_dir($copyTo)) {
                $output->writeln('<error>--copy-to: directory not found.</error>');

                return self::FAILURE;
            }
            foreach ($present['files'] as $file) {
                $source = $runs->file($runId, $file['key']);
                if (!copy($source['path'], rtrim($copyTo, '/') . '/' . $source['name'])) {
                    $output->writeln('<error>--copy-to: ' . $source['name'] . ' could not be written.</error>');

                    return self::FAILURE;
                }
                $this->container->get(ExportDetails::class)->downloaded($runId, $file['key'], LogMessage::USER_CONSOLE);
            }
        }

        return $present['status'] === 'done' ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null
     */
    private static function period(InputInterface $input): ?array
    {
        $month = $input->getOption('month');
        if (\is_string($month)) {
            $from = DateTimeImmutable::createFromFormat('!Y-m', $month);

            return $from !== false && $from->format('Y-m') === $month ? [$from, $from->modify('last day of this month')] : null;
        }
        $from = self::date($input->getOption('from'));
        $to = self::date($input->getOption('to'));

        return $from !== null && $to !== null ? [$from, $to] : null;
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (!\is_string($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function flag(mixed $value, bool $default): bool
    {
        return \is_string($value) ? \in_array(strtolower($value), ['1', 'true', 'yes', 'ja'], true) : $default;
    }

    private static function euro(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }
}
