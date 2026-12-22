<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Commands;

use Nuevo5\Components\Plugin\LoadCheck\PluginLoadException;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadResult;
use Shopware\Components\CacheManager;
use Shopware\Components\Plugin\Context\InstallContext;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

abstract class PluginCommand extends ShopwareCommand
{
    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        parent::configure();

        $this->addOption(
            'clear-cache',
            'c',
            InputOption::VALUE_NONE,
            'Clear any neccessary caches'
        );
    }

    /**
     * @param InstallContext ...$contexts
     */
    protected function clearCachesIfRequested(InputInterface $input, OutputInterface $output, ...$contexts)
    {
        if (!empty($input->getOption('clear-cache'))) {
            $this->clearCaches($output, ...$contexts);
        } elseif (!empty($this->getScheduledCaches(...$contexts))) {
            $output->writeln([
                'Consider sw:cache:clear to clear all relevant caches and see the latest changes.',
                'Try the --clear-cache option to do so automatically.',
            ]);
        }
    }

    /**
     * nuevo5: the shop could not be started with the plugin beforehand, so nobody knows whether it works.
     */
    protected function hintAtSkippedLoadCheck(OutputInterface $output, InstallContext $context): void
    {
        if ($context->getLoadCheck() === PluginLoadResult::SKIPPED) {
            $output->writeln([
                sprintf('<comment>The shop could not try the plugin beforehand. %s</comment>', OutputFormatter::escape($context->getLoadCheckReason() ?? 'The plugin log has the reason.')),
                '<comment>Please check the shop now.</comment>',
                sprintf('<comment>If it no longer starts: php bin/console nuevo5:plugin:rescue %s</comment>', $context->getPlugin()->getName()),
            ]);
        }
    }

    /**
     * nuevo5: the shop does not start with the plugin.
     */
    protected function writeLoadProblem(OutputInterface $output, PluginLoadException $exception): void
    {
        $output->writeln(sprintf('<error>%s</error>', OutputFormatter::escape($exception->getMessage())));
    }

    /**
     * @param InstallContext ...$contexts
     */
    protected function clearCaches(OutputInterface $output, ...$contexts)
    {
        $cacheManager = $this->container->get(CacheManager::class);
        $cacheTags = $this->getScheduledCaches(...$contexts);
        if ($cacheManager->clearByTags($cacheTags)) {
            $output->writeln(sprintf('Caches cleared (%s).', implode(', ', $cacheTags)));
        }
    }

    /**
     * @param InstallContext ...$contexts
     *
     * @return string[]
     */
    protected function getScheduledCaches(...$contexts)
    {
        $tags = [];

        foreach ($contexts as $context) {
            if (!$context instanceof InstallContext || !\array_key_exists('cache', $context->getScheduled())) {
                continue;
            }

            $tags = array_merge($tags, $context->getScheduled()['cache']);
        }

        return array_unique($tags);
    }
}
