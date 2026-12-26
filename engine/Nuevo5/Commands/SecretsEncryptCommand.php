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
use Nuevo5\Components\Config\Secret\SecretKeys;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Encrypts the passwords and keys in the database, also those in the tables of plugins. Makes the key file if there is no
 * key yet.
 */
class SecretsEncryptCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:secrets:encrypt')
            ->setDescription('Encrypts stored passwords and keys; makes the key file if there is no key yet.')
            ->addOption('new-key', null, InputOption::VALUE_NONE, 'Make a new key although the old one is lost. The values encrypted with it have to be entered again.')
            ->addOption('discard-lost', null, InputOption::VALUE_NONE, 'Give up the values that cannot be decrypted, for good: settings become empty, incoming webhooks get a new secret.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $conversion = $this->container->get(SecretConversion::class);
        $keys = $this->container->get(SecretKeys::class);
        if (!$keys->isAllowed()) {
            $output->writeln('<error>Encryption is switched off in config.php ("nuevo5_secrets").</error>');

            return self::FAILURE;
        }
        try {
            $conversion->switchOn();
            if ($keys->current() === null) {
                if ($keys->problem() !== null) {
                    $output->writeln('<error>The key cannot be used. See nuevo5:secrets:status.</error>');

                    return self::FAILURE;
                }
                if (!$input->getOption('new-key') && ($conversion->status()->missing !== [] || $conversion->encryptedElsewhere() !== [])) {
                    $output->writeln('<error>Some values are encrypted with a key that is missing. Restore the key file, or use --new-key and enter these values again (nuevo5:secrets:status).</error>');

                    return self::FAILURE;
                }
                $conversion->createKey();
                $output->writeln('Key file: ' . OutputFormatter::escape($keys->file->path()));
                $output->writeln('<comment>Back it up apart from the database, and copy it to every web server of this shop.</comment>');
            }
            $output->writeln(\sprintf('Encrypted: %d', $conversion->encrypt()));
            $results = $conversion->encryptPlugins();
            if ($input->getOption('discard-lost')) {
                $output->writeln(\sprintf('Given up: %d', $conversion->discardLost()));
                $left = \count($conversion->status()->unreadable);
                if ($left > 0) {
                    $output->writeln(\sprintf('Webhooks that need a new secret from the backend: %d (nuevo5:secrets:status)', $left));
                }
            }
            $isComplete = PluginSecretOutput::write($output, $results, true);
            if ($input->getOption('discard-lost')) {
                $output->writeln('Given up in the tables of plugins:');
                $isComplete = PluginSecretOutput::write($output, $conversion->discardLostOfPlugins(), true);
            }
            PluginSecretOutput::writeAbsent($output, $conversion->absentPlugins());
        } catch (SecretKeyException $exception) {
            $output->writeln('<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>');

            return self::FAILURE;
        }

        return $isComplete ? self::SUCCESS : self::FAILURE;
    }
}
