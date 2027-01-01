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

use Nuevo5\Components\Datev\DatevException;
use Nuevo5\Components\Datev\ExportDetails;
use Nuevo5\Components\Datev\ExportProtocol;
use Nuevo5\Components\Datev\LogMessage;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Proof of the handover of a final DATEV export on the console: writes the protocol (PDF and CSV with all documents)
 * and compares the export with the files on the server and the documents in the shop.
 */
class DatevProtocolCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:datev:protocol')
            ->setDescription('Handover protocol of a final DATEV export: --copy-to writes PDF and CSV, --check compares it with the shop.')
            ->addArgument('export', InputArgument::REQUIRED, 'Number of the final export (see nuevo5:datev:unlock)')
            ->addOption('copy-to', null, InputOption::VALUE_REQUIRED, 'Directory to write the protocol into')
            ->addOption('lang', null, InputOption::VALUE_REQUIRED, 'Language of the PDF (de/en)', 'de')
            ->addOption('check', null, InputOption::VALUE_NONE, 'Compare files and documents; exit code 2 if something differs');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $export = $input->getArgument('export');
        $copyTo = $input->getOption('copy-to');
        $check = (bool) $input->getOption('check');
        $language = $input->getOption('lang');
        if (!\is_string($export) || preg_match('/^\d+$/', $export) !== 1 || (!\is_string($copyTo) && !$check) || !\is_string($language) || !\in_array($language, ExportProtocol::LANGUAGES, true)) {
            $output->writeln('<error>Give the number of the export and --copy-to or --check; --lang is de or en.</error>');

            return self::INVALID;
        }
        try {
            if (\is_string($copyTo)) {
                if (!is_dir($copyTo)) {
                    $output->writeln('<error>--copy-to: directory not found.</error>');

                    return self::FAILURE;
                }
                $protocol = $this->container->get(ExportProtocol::class);
                $pdf = $protocol->pdf((int) $export, $language);
                $csv = $protocol->csv((int) $export);
                $written = file_put_contents($copyTo . '/' . $pdf['name'], $pdf['content']) !== false && copy($csv['path'], $copyTo . '/' . $csv['name']);
                $hash = (string) hash_file('sha256', $csv['path']);
                unlink($csv['path']);
                if (!$written) {
                    $output->writeln('<error>--copy-to: the files could not be written.</error>');

                    return self::FAILURE;
                }
                $details = $this->container->get(ExportDetails::class);
                $details->noteDownload((int) $export, $pdf['name'], hash('sha256', $pdf['content']), LogMessage::USER_CONSOLE);
                $details->noteDownload((int) $export, $csv['name'], $hash, LogMessage::USER_CONSOLE);
                $output->writeln(\sprintf('Written: %s, %s', $pdf['name'], $csv['name']));
            }
            if (!$check) {
                return self::SUCCESS;
            }
            $result = $this->container->get(ExportDetails::class)->check((int) $export);
        } catch (DatevException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return self::FAILURE;
        }
        $output->writeln(\sprintf('Checked: %d documents, %d files.', $result['documents'], $result['files']));
        foreach ($result['findings'] as $finding) {
            $output->writeln(\sprintf('<comment>%s %s</comment>', $finding['code'], $finding['name']));
        }
        if ($result['more'] > 0) {
            $output->writeln(\sprintf('<comment>… and %d more</comment>', $result['more']));
        }
        $output->writeln($result['ok'] ? 'Everything is as it was handed over.' : 'Something differs, see above.');

        return $result['ok'] ? self::SUCCESS : 2;
    }
}
