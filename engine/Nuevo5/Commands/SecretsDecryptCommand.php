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
 * Stores all passwords and keys as plain text again, e.g. before going back to an older version, and switches encryption
 * off. Stops before it changes anything if a plugin with encrypted values cannot take part: an older version could not
 * read them.
 */
class SecretsDecryptCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:secrets:decrypt')
            ->setDescription('Stores passwords and keys as plain text again and switches encryption off.')
            ->addOption('skip-plugins', null, InputOption::VALUE_NONE, 'Go on although a plugin with encrypted values is switched off or does not work. Its values stay encrypted.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $conversion = $this->container->get(SecretConversion::class);
        $escape = static fn (array $names): string => OutputFormatter::escape(implode(', ', $names));
        try {
            $failed = [];
            foreach ($conversion->pluginStatus() as $result) {
                if ($result->failure !== null) {
                    $failed[] = $result->plugin;
                }
            }
            $absent = array_values(array_unique([...$conversion->absentPlugins(), ...$failed]));
            if ($absent !== [] && !$input->getOption('skip-plugins')) {
                $output->writeln(\sprintf('<error>Nothing was changed. These plugins keep encrypted values, but are switched off or do not work: %s</error>', $escape($absent)));
                $output->writeln('Switch them on and run the command again. With --skip-plugins their values stay encrypted; an older version cannot read them.');

                return self::FAILURE;
            }
            $output->writeln(\sprintf('Decrypted: %d', $conversion->decrypt()));
            $isComplete = PluginSecretOutput::write($output, $conversion->decryptPlugins(), true);
            $elsewhere = $conversion->encryptedElsewhere();
        } catch (SecretKeyException $exception) {
            $output->writeln('<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>');

            return self::FAILURE;
        }
        $output->writeln('The keys were kept: backups may need them.');
        $left = \count($conversion->status()->unreadable);
        if ($left > 0) {
            $output->writeln(\sprintf('<error>Cannot be decrypted and unchanged: %d. See nuevo5:secrets:status.</error>', $left));
        }
        if ($elsewhere !== []) {
            $output->writeln(\sprintf('<error>These columns still contain encrypted values: %s</error>', $escape($elsewhere)));
            $output->writeln('They belong to a plugin that is switched off, uninstalled or too old for this command. Do not go back to an older version before they are decrypted, or nobody needs them any more.');
        }

        return $left > 0 || !$isComplete || $elsewhere !== [] ? self::FAILURE : self::SUCCESS;
    }
}
