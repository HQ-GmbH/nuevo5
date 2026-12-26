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

use Nuevo5\Components\Cache\CacheDirectory;
use Nuevo5\Components\Cache\CacheMark;
use Nuevo5\Components\HttpCache\CacheServers;
use RuntimeException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

class CacheClearCommand extends ShopwareCommand
{
    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $this
            ->setName('sw:cache:clear')
            ->setDescription('Clears the cache')
        ;
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $outputIsVerbose = $output->isVerbose();
        $io = new SymfonyStyle($input, $output);

        $realCacheDir = $this->getContainer()->getParameter('kernel.cache_dir');

        if (!\is_string($realCacheDir)) {
            throw new RuntimeException('Parameter kernel.cache_dir needs to be a string');
        }

        // Left behind by an interrupted call of an earlier version
        $oldCacheDir = substr($realCacheDir, 0, -1) . (substr($realCacheDir, -1) === '~' ? '+' : '~');
        $filesystem = $this->getContainer()->get('file_system');

        if (!is_writable($realCacheDir)) {
            throw new RuntimeException(sprintf('Unable to write into directory "%s"', $realCacheDir));
        }

        if ($filesystem->exists($oldCacheDir)) {
            $filesystem->remove($oldCacheDir);
        }

        $kernel = $this->getContainer()->get('kernel');
        $io->comment(sprintf('Clearing the cache for the <info>%s</info> environment', $kernel->getEnvironment()));

        // nuevo5: read before the cached settings are gone
        $cacheServers = null;
        $addresses = [];
        try {
            $cacheServers = $this->getContainer()->get(CacheServers::class);
            $addresses = $cacheServers->addresses();
        } catch (Throwable) {
            // The cache can also be cleared without the database
        }

        // Requests that are running or start in the meantime find an empty cache directory at every moment
        CacheDirectory::clear($realCacheDir, $this->getSubdirectories($realCacheDir));
        // Requests in the meantime may have kept old settings in the memory of PHP-FPM
        CacheMark::renew($realCacheDir);
        if ($outputIsVerbose) {
            $io->comment('Finished');
        }

        // nuevo5: pages in a cache server in front of the shop name the old files of the theme
        if ($addresses !== [] && $cacheServers !== null && !$cacheServers->ban($addresses)) {
            $io->warning(sprintf('The cache server in front of the shop did not clear its pages: %s', implode(', ', array_map(CacheServers::name(...), $addresses))));
        }

        $io->success(sprintf('Cache for the "%s" environment was successfully cleared.', $kernel->getEnvironment()));

        return 0;
    }

    /**
     * @return list<string> cache directories of the configuration below the given one
     */
    private function getSubdirectories(string $cacheDir): array
    {
        $config = $this->getContainer()->get('kernel')->getConfig();
        $directories = [
            $config['cache']['backendOptions']['cache_dir'] ?? null,
            $config['hook']['proxyDir'] ?? null,
            $config['model']['attributeDir'] ?? null,
            $config['model']['proxyDir'] ?? null,
            $config['template']['compileDir'] ?? null,
            $config['template']['cacheDir'] ?? null,
            $config['httpcache']['cache_dir'] ?? null,
            $config['mpdf']['defaultConfig']['tempDir'] ?? null,
            $config['pdf']['tempDir'] ?? null,
            $config['pdf']['fontCache'] ?? null,
        ];

        $result = [];
        foreach ($directories as $directory) {
            if (\is_string($directory) && str_starts_with($directory, $cacheDir . '/')) {
                $result[] = trim(substr($directory, \strlen($cacheDir)), '/');
            }
        }

        return array_values(array_unique($result));
    }
}
