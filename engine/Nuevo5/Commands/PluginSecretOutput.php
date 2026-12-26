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

use Nuevo5\Components\Config\Secret\PluginSecretResult;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * What the commands nuevo5:secrets:* say about encrypted values in tables of plugins.
 */
final class PluginSecretOutput
{
    /**
     * @param list<PluginSecretResult> $results
     * @param bool                     $changes the results of a conversion, else of the status
     *
     * @return bool whether every plugin could do its part and every value can be read
     */
    public static function write(OutputInterface $output, array $results, bool $changes): bool
    {
        $isComplete = true;
        foreach ($results as $result) {
            $plugin = OutputFormatter::escape($result->plugin);
            if ($result->failure !== null) {
                $isComplete = false;
                $output->writeln(\sprintf('<error>Plugin %s failed, not all of its values were reached: %s</error>', $plugin, OutputFormatter::escape($result->failure)));
                continue;
            }
            $output->writeln($changes
                ? \sprintf('Plugin %s, changed: %d', $plugin, $result->changed)
                : \sprintf('Plugin %s, encrypted: %d, with an older key: %d, plain: %d', $plugin, $result->sealed, $result->old, $result->plain));
            if ($result->lost > 0) {
                $isComplete = false;
                $output->writeln(\sprintf('<error>Plugin %s, cannot be decrypted: %d</error>', $plugin, $result->lost));
                foreach ($changes ? [] : $result->unreadable as $place) {
                    $output->writeln('  - ' . OutputFormatter::escape($place));
                }
            }
        }

        return $isComplete;
    }

    /**
     * @param list<string> $plugins
     */
    public static function writeAbsent(OutputInterface $output, array $plugins): void
    {
        if ($plugins !== []) {
            $output->writeln(\sprintf('<comment>These plugins keep encrypted values, but are switched off or do not work: %s. Their values stay as they are and need the keys they have now. Switch the plugins on and run nuevo5:secrets:encrypt again.</comment>', OutputFormatter::escape(implode(', ', $plugins))));
        }
    }
}
