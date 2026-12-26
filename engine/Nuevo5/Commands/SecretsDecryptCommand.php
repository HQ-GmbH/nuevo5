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
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Stores all passwords and keys as plain text again, e.g. before going back to an older version, and switches encryption
 * off.
 */
class SecretsDecryptCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:secrets:decrypt')
            ->setDescription('Stores passwords and keys as plain text again and switches encryption off.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $conversion = $this->container->get(SecretConversion::class);
        try {
            $output->writeln(\sprintf('Decrypted: %d', $conversion->decrypt()));
        } catch (SecretKeyException $exception) {
            $output->writeln('<error>' . OutputFormatter::escape($exception->getMessage()) . '</error>');

            return self::FAILURE;
        }
        $output->writeln('The keys were kept: backups may need them.');
        $left = \count($conversion->status()->unreadable);
        if ($left > 0) {
            $output->writeln(\sprintf('<error>Cannot be decrypted and unchanged: %d. See nuevo5:secrets:status.</error>', $left));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
