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
use Nuevo5\Components\Datev\DatevStatus;
use Nuevo5\Components\Datev\LogMessage;
use Nuevo5\Components\Datev\OssTaxRules;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * OSS tax rules: compares the rules of the shop per EU country with the shipped VAT rates and takes them over, or
 * switches the suggested rules on and off ("OSS anwenden"). Own rules of the operator are never changed.
 */
class DatevOssRulesCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:datev:oss-rules')
            ->setDescription('Compares the tax rules per EU country with the shipped VAT rates; takes them over or switches OSS on/off.')
            ->addOption('apply', null, InputOption::VALUE_REQUIRED, '"standard": take over the standard rate of all countries (suggested rules only)')
            ->addOption('country', null, InputOption::VALUE_REQUIRED, 'Country (ISO code) for --rate')
            ->addOption('tax-group', null, InputOption::VALUE_REQUIRED, 'ID of the tax group for --rate')
            ->addOption('rate', null, InputOption::VALUE_REQUIRED, 'Rate to take over for --country and --tax-group (one of the shipped rates)')
            ->addOption('on', null, InputOption::VALUE_NONE, 'OSS anwenden: switch the suggested rules on')
            ->addOption('off', null, InputOption::VALUE_NONE, 'Switch the suggested rules off')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rules = $this->container->get(OssTaxRules::class);
        $seller = $this->container->get(DatevStatus::class)->sellerCountry();
        try {
            if ($input->getOption('on') || $input->getOption('off')) {
                $count = $rules->setApplied($seller, (bool) $input->getOption('on'), LogMessage::USER_CONSOLE);
                $output->writeln(\sprintf('%d suggested tax rules switched %s.', $count, $input->getOption('on') ? 'on' : 'off'));
            } elseif ($input->getOption('apply') === 'standard') {
                $result = $rules->applyStandard($seller, LogMessage::USER_CONSOLE);
                $output->writeln(\sprintf('Standard rates taken over: %d created, %d updated, %d own rules unchanged.', $result['created'], $result['updated'], $result['own']));
            } elseif ($input->getOption('rate') !== null) {
                $result = $rules->apply($seller, (string) $input->getOption('country'), (int) $input->getOption('tax-group'), (float) str_replace(',', '.', (string) $input->getOption('rate')), LogMessage::USER_CONSOLE);
                $output->writeln(\sprintf('Taken over: %d created, %d updated, %d own rules unchanged.', $result['created'], $result['updated'], $result['own']));
            }
        } catch (DatevException $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return self::FAILURE;
        }

        $overview = $rules->overview($seller);
        if ($input->getOption('json')) {
            $output->writeln((string) json_encode($overview, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }
        $output->writeln(\sprintf('Source: %s. OSS applied: %s (%d of %d suggested rules on).', $overview['source'], $overview['applied'] ? 'yes' : 'no', $overview['prefilledActive'], $overview['prefilled']));
        $table = new Table($output);
        $table->setHeaders(['Country', 'Tax group', 'Shipped', 'Shop', 'Status']);
        foreach ($overview['countries'] as $country) {
            foreach ($country['groups'] as $group) {
                $shop = [];
                foreach ($group['rules'] as $entry) {
                    if ($entry['rule'] !== null) {
                        $shop[] = \sprintf('%s %s%s%s', $entry['customerGroup'], number_format($entry['rule']['rate'], 2, ',', ''), $entry['rule']['active'] ? '' : ' (off)', $entry['rule']['prefilled'] ? '' : ' (own)');
                    }
                }
                $shipped = $group['expected'] !== null ? number_format($group['expected'], 2, ',', '') : 'check per product: ' . implode(' / ', array_map(static fn (float $rate): string => number_format($rate, 2, ',', ''), $group['suggestions']));
                $table->addRow([$country['country'], \sprintf('%d (%s %%)', $group['taxGroupId'], number_format($group['taxGroupRate'], 2, ',', '')), $shipped, implode(', ', $shop), $group['status']]);
            }
        }
        $table->render();

        return self::SUCCESS;
    }
}
