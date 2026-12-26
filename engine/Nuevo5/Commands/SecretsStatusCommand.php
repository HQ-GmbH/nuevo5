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
use Nuevo5\Components\Config\Secret\StoredSecret;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Shows whether the passwords and keys in the database are encrypted, and names the ones nobody can read. Values and keys
 * are never shown.
 */
class SecretsStatusCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:secrets:status')
            ->setDescription('Shows whether stored passwords and keys are encrypted. Exit code 1: some cannot be read.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $conversion = $this->container->get(SecretConversion::class);
        $status = $conversion->status();
        $output->writeln('Encryption: ' . match (true) {
            !$status->allowed => 'off ("nuevo5_secrets" in config.php)',
            !$status->enabled => 'off (nuevo5:secrets:decrypt), switch on with nuevo5:secrets:encrypt',
            default => 'on',
        });
        $output->writeln('Key: ' . match ($status->problem) {
            SecretKeys::PROBLEM_CONFIG => '<error>a key in config.php is not valid (Base64 of 32 bytes)</error>',
            SecretKeys::PROBLEM_UNREADABLE => '<error>the key file cannot be read by this user</error>',
            SecretKeys::PROBLEM_INVALID => '<error>the key file is damaged, restore it from your backup</error>',
            null => match ($status->source) {
                SecretKeys::SOURCE_CONFIG => 'config.php',
                SecretKeys::SOURCE_FILE => 'file ' . OutputFormatter::escape($this->container->get(SecretKeys::class)->file->path()),
                null => 'none, create one with nuevo5:secrets:encrypt',
            },
        } . ($status->keyId !== null ? ' (' . $status->keyId . ')' : ''));
        $output->writeln(\sprintf('Encrypted: %d, with an older key: %d, plain: %d', $status->sealed, $status->old, \count($status->plain)));
        self::listSecrets($output, $status->plain);
        if ($status->unreadable !== []) {
            $output->writeln(\sprintf('<error>Cannot be decrypted, count as empty: %d</error>', \count($status->unreadable)));
            self::listSecrets($output, $status->unreadable);
        }
        $lost = \count($status->unreadable);
        $missing = $status->missing;
        try {
            $plugins = $conversion->pluginStatus();
            $isComplete = PluginSecretOutput::write($output, $plugins, false);
            PluginSecretOutput::writeAbsent($output, $conversion->absentPlugins());
        } catch (SecretKeyException $exception) {
            $output->writeln('<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>');
            $plugins = [];
            $isComplete = false;
        }
        foreach ($plugins as $result) {
            $lost += $result->lost;
            $missing = [...$missing, ...$result->missing];
        }
        if ($missing !== []) {
            $output->writeln('Missing keys: ' . implode(', ', array_unique($missing)));
        }
        if ($lost === 0) {
            return $isComplete ? self::SUCCESS : self::FAILURE;
        }
        $output->writeln('Restore the key file from your backup, or enter these values again in the backend. If the key is lost for good: nuevo5:secrets:encrypt --new-key --discard-lost');

        return self::FAILURE;
    }

    /**
     * @param list<StoredSecret> $secrets
     */
    private static function listSecrets(OutputInterface $output, array $secrets): void
    {
        foreach ($secrets as $secret) {
            $output->writeln('  - ' . OutputFormatter::escape($secret->label()));
        }
    }
}
