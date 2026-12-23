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

namespace Nuevo5\PluginSdk\Internal;

use Closure;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Stringable;
use Throwable;
use Zend_Cache_Core;

/**
 * Writes to the core log and remembers what was logged about a plugin (context "plugin"). So the trial start and the
 * check command report the same mistakes the registers leave out while the shop is running. Every request of a shop with
 * a faulty plugin comes here, so the core log gets the same mistake only once an hour.
 *
 * @phpstan-type Fault array{plugin: string, level: 'error'|'warning', message: string, exception: Throwable|null}
 */
final class PluginFaults extends AbstractLogger
{
    /**
     * The same mistake is in the log once in this time, however many requests run into it
     */
    private const SECONDS = 3600;

    private const CACHE_ID = 'nuevo5_plugin_fault_';

    /**
     * @var array<string, Fault>
     */
    private array $faults = [];

    /**
     * @param (Closure(): Zend_Cache_Core)|null $cache remembers what is in the log, only asked for a mistake; null: every request writes it
     */
    public function __construct(private readonly LoggerInterface $logger, private readonly ?Closure $cache = null)
    {
    }

    /**
     * @param array<mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $plugin = $context['plugin'] ?? null;
        if (\is_string($plugin) && \in_array($level, [LogLevel::ERROR, LogLevel::WARNING], true)) {
            $exception = $context['exception'] ?? null;
            $key = $plugin . "\0" . $level . "\0" . $message;
            if (isset($this->faults[$key])) {
                // Several places of one request use the same services
                return;
            }
            $this->faults[$key] = [
                'plugin' => $plugin,
                'level' => $level,
                'message' => (string) $message,
                'exception' => $exception instanceof Throwable ? $exception : null,
            ];
            if ($this->isInTheLog($key)) {
                return;
            }
        }
        $this->logger->log($level, $message, $context);
    }

    /**
     * @return list<Fault>
     */
    public function of(string $plugin): array
    {
        return array_values(array_filter($this->faults, static fn (array $fault): bool => $fault['plugin'] === $plugin));
    }

    /**
     * True if another request has written the mistake in the last hour, otherwise it is noted for the next ones. Clearing
     * the cache starts anew.
     */
    private function isInTheLog(string $key): bool
    {
        if ($this->cache === null) {
            return false;
        }
        try {
            $cache = ($this->cache)();
            $id = self::CACHE_ID . hash('xxh128', $key);
            if ($cache->load($id) !== false) {
                return true;
            }
            $cache->save('1', $id, [], self::SECONDS);
        } catch (Throwable) {
            // Rather too many entries than none
        }

        return false;
    }
}
