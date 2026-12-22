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

namespace Nuevo5\AdminApi\Cache;

use Psr\Log\LoggerInterface;
use Shopware\Components\CacheManager;
use Throwable;

/**
 * Size and place of the caches, as in the classic performance module. Counting the files of a large HTTP cache can take
 * a few seconds.
 *
 * @phpstan-type CacheInfo array{name: string, clearedBy: string, status: string, backend: string|null, directory: string|null, files: int|null, size: int|null, freeSpace: int|null}
 */
final class CacheOverview
{
    private const UNITS = ['B' => 0, 'KB' => 1, 'MB' => 2, 'GB' => 3, 'TB' => 4];

    public function __construct(private readonly CacheManager $cacheManager, private readonly LoggerInterface $logger)
    {
    }

    /**
     * @return list<CacheInfo>
     */
    public function all(): array
    {
        return [
            $this->info('config', CacheCleaner::CONFIG, fn (): array => $this->cacheManager->getConfigCacheInfo()),
            $this->info('http', CacheCleaner::HTTP, fn (): array => $this->cacheManager->getHttpCacheInfo()),
            $this->info('template', CacheCleaner::TEMPLATE, fn (): array => $this->cacheManager->getTemplateCacheInfo()),
            $this->info('theme', CacheCleaner::THEME, fn (): array => $this->cacheManager->getThemeCacheInfo()),
            $this->info('hook-proxies', CacheCleaner::PROXY, fn (): array => $this->cacheManager->getShopwareProxyCacheInfo()),
            $this->info('model-proxies', CacheCleaner::PROXY, fn (): array => $this->cacheManager->getDoctrineProxyCacheInfo()),
            $this->info('opcache', CacheCleaner::PROXY, fn (): array => $this->cacheManager->getOpCacheCacheInfo()),
        ];
    }

    /**
     * "12.5 MB" of CacheManager::encodeSize() in bytes, therefore rounded; null for anything else.
     */
    public static function bytes(mixed $size): ?int
    {
        if (!\is_string($size) || preg_match('/^(\d+(?:\.\d+)?) (B|KB|MB|GB|TB)$/D', $size, $match) !== 1) {
            return null;
        }

        return (int) round((float) $match[1] * 1024 ** self::UNITS[$match[2]]);
    }

    /**
     * @param callable(): array<string, mixed> $read
     *
     * @return CacheInfo
     */
    private function info(string $name, string $clearedBy, callable $read): array
    {
        try {
            $info = $read();
        } catch (Throwable $exception) {
            // E.g. files that another request removes while they are counted
            $this->logger->warning('Reading the size of a cache failed.', ['cache' => $name, 'exception' => $exception::class]);
            $info = ['message' => 'failed'];
        }
        $message = $info['message'] ?? null;
        $directory = \is_string($info['dir'] ?? null) ? $info['dir'] : null;
        $backend = $info['backend'] ?? null;

        return [
            'name' => $name,
            'clearedBy' => $clearedBy,
            'status' => match (true) {
                $message === 'Cache dir not exists' => 'empty',
                $message === 'Cache dir is not writable' => 'not_writable',
                $message !== null => 'unavailable',
                // Without any information: the HTTP cache is switched off in config.php
                !isset($info['files']) => 'off',
                default => 'ok',
            },
            'backend' => \is_string($backend) && $backend !== 'Unknown' ? $backend : null,
            // Folders outside the shop would show the structure of the server
            'directory' => $directory === null || str_starts_with($directory, '/') ? null : $directory,
            'files' => is_numeric($info['files'] ?? null) ? (int) $info['files'] : null,
            'size' => self::bytes($info['size'] ?? null),
            'freeSpace' => self::bytes($info['freeSpace'] ?? null),
        ];
    }
}
