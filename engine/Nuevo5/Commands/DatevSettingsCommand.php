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

use JsonException;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Datev\LogMessage;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows or changes the DATEV settings: --set field=value (value as JSON, e.g. --set active=true --set
 * consultantNumber=12345), --chart SKR03|SKR04 with the defaults for empty accounts (--replace-accounts: all).
 * Checked like the settings page.
 */
class DatevSettingsCommand extends ShopwareCommand
{
    private const NUMBERS = ['accountLength', 'ossThreshold', 'ossWarnPercent', 'retentionDays'];

    protected function configure(): void
    {
        $this
            ->setName('nuevo5:datev:settings')
            ->setDescription('Shows or changes the DATEV settings (JSON).')
            ->addOption('set', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'field=value, value as JSON')
            ->addOption('chart', null, InputOption::VALUE_REQUIRED, 'SKR03 or SKR04; fills empty accounts with the defaults')
            ->addOption('replace-accounts', null, InputOption::VALUE_NONE, 'With --chart: replace all accounts with the defaults');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $store = $this->container->get(DatevSettingsStore::class);
        $settings = $store->load();
        $changes = [];
        foreach ((array) $input->getOption('set') as $pair) {
            [$field, $value] = explode('=', (string) $pair, 2) + [1 => ''];
            try {
                $decoded = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                // A plain text without quotes
                $decoded = $value;
            }
            // Numbers such as the consultant number are texts, except for the numeric settings
            $changes[$field] = (\is_int($decoded) || \is_float($decoded)) && !\in_array($field, self::NUMBERS, true) ? $value : $decoded;
        }
        $chart = $input->getOption('chart');
        if ($changes === [] && $chart === null) {
            $output->writeln((string) json_encode($settings->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }
        if ($chart !== null) {
            $changes['chart'] = $chart;
        }
        [$settings, $errors] = DatevSettings::validate($changes, $settings);
        if ($errors !== []) {
            foreach ($errors as $error) {
                $output->writeln(\sprintf('<error>%s: %s</error>', $error['field'], $error['code']));
            }

            return self::INVALID;
        }
        if ($chart !== null && $settings->chart !== '') {
            $settings = $settings->withChart($settings->chart, (bool) $input->getOption('replace-accounts'));
        }
        $store->save($settings, LogMessage::USER_CONSOLE);
        $output->writeln('Saved.');

        return self::SUCCESS;
    }
}
