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

use Nuevo5\Components\Config\Secret\SecretConversion;
use Nuevo5\Components\Config\Secret\SecretKeyException;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Changes the key of the stored passwords and keys and encrypts them again, also those in the tables of plugins. The old
 * key stays in the file until --forget-old, because backups need it. That option stops as long as anything in the
 * database needs an old key.
 */
class SecretsChangeKeyCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:secrets:change-key')
            ->setDescription('Changes the key of stored passwords and keys and encrypts them again.')
            ->addOption('prepare', null, InputOption::VALUE_NONE, 'Only add the new key to the file. Copy the file to every web server, then run the command again without this option.')
            ->addOption('forget-old', null, InputOption::VALUE_NONE, 'Only remove old keys, if nothing in the database needs them any more. Backups encrypted with them can no longer be read.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $conversion = $this->container->get(SecretConversion::class);
        $prepare = (bool) $input->getOption('prepare');
        $forget = (bool) $input->getOption('forget-old');
        if ($prepare && $forget) {
            $output->writeln('<error>Use only one of the options.</error>');

            return self::INVALID;
        }
        try {
            if ($prepare) {
                $conversion->prepareKey();
                $output->writeln('New key added. Copy the key file to every web server, then run the command again without --prepare.');
            } elseif ($forget) {
                $conversion->forgetOldKeys();
                $output->writeln('Old keys removed. Copy the key file to every web server.');
            } else {
                $output->writeln(\sprintf('Key changed, encrypted again: %d', $conversion->changeKey()));
                // First of all: the key is in use from now on, even if a plugin stops the rest
                $output->writeln('Back up the key file and copy it to every web server. Old keys stay in it until --forget-old.');
                $isComplete = PluginSecretOutput::write($output, $conversion->encryptPlugins(), true);
                PluginSecretOutput::writeAbsent($output, $conversion->absentPlugins());
                if (!$isComplete) {
                    return self::FAILURE;
                }
            }
        } catch (SecretKeyException $exception) {
            $output->writeln('<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
