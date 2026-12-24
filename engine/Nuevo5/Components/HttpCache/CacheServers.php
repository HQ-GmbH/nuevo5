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

namespace Nuevo5\Components\HttpCache;

use Closure;
use GuzzleHttp\Promise\Utils;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Shopware\Components\HttpClient\GuzzleFactory;
use Shopware\Components\Plugin\CachedConfigReader;
use Throwable;

/**
 * Cache servers in front of the shop, e.g. Varnish (docs/handbuch/varnish.md): setting "proxy" of the plugin
 * "HttpCache", several addresses separated by commas.
 *
 * Saving in the backend waits for them, therefore: all at the same time, with short limits, and a server that did not
 * answer is left alone for a while. As it missed something, it then has to clear everything.
 */
class CacheServers
{
    public const OK = 'ok';
    public const UNREACHABLE = 'unreachable';
    public const REFUSED = 'refused';
    public const UNEXPECTED = 'unexpected';

    /**
     * Seconds
     */
    private const CONNECT_TIMEOUT = 1;
    private const TIMEOUT = 3;
    private const PAUSE = 30;

    /**
     * No page has this id, so asking for it removes nothing.
     */
    private const TRIAL_ID = 'nuevo5-check';

    /**
     * @var array<string, float> address => time of the last failure
     */
    private array $failed = [];

    private bool $clearFailed = false;

    /**
     * @param (Closure(): float)|null $clock seconds, for tests
     */
    public function __construct(
        private readonly GuzzleFactory $guzzleFactory,
        private readonly CachedConfigReader $configReader,
        private readonly LoggerInterface $logger,
        private readonly PurgeTimes $purgeTimes,
        private readonly ?Closure $clock = null,
    ) {
    }

    /**
     * @return list<string> empty without a cache server
     */
    public function addresses(): array
    {
        $setting = $this->configReader->getByPluginName('HttpCache')['proxy'] ?? null;

        return self::split(\is_string($setting) ? $setting : '');
    }

    /**
     * @return list<string>
     */
    public static function split(string $setting): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), explode(',', $setting)), static fn (string $address): bool => $address !== '')));
    }

    /**
     * Removes the pages with this id, or all pages.
     *
     * @param list<string> $addresses
     *
     * @return bool true if every server has done it
     */
    public function ban(array $addresses, ?string $cacheId = null): bool
    {
        // First, so that a page that is being created with the former values is not stored after the server has cleared
        $this->purgeTimes->note((string) $cacheId);

        $now = $this->now();
        $requests = [];
        $success = true;
        foreach ($addresses as $address) {
            $failedAt = $this->failed[$address] ?? null;
            if ($failedAt !== null && $now - $failedAt < self::PAUSE) {
                $success = false;
                continue;
            }
            $requests[$address] = $failedAt === null ? $cacheId : null;
        }

        foreach ($this->send($requests) as $address => $answer) {
            if ($answer['state'] === self::OK) {
                unset($this->failed[$address]);
                continue;
            }
            $success = false;
            $this->failed[$address] = $this->now();
            $this->logger->error('A cache server in front of the shop did not remove changed pages.', [
                'server' => self::name($address),
                'reason' => $answer['state'],
                'status' => $answer['status'],
            ]);
        }
        if ($cacheId === null || $cacheId === '') {
            $this->clearFailed = !$success;
        }

        return $success;
    }

    /**
     * Whether a server kept its pages when all were to be removed the last time.
     */
    public function clearFailed(): bool
    {
        return $this->clearFailed;
    }

    /**
     * Asks every configured server without removing a page.
     *
     * @return array<string, array{state: string, status: int, varnish: bool}> by address
     */
    public function check(): array
    {
        return $this->send(array_fill_keys($this->addresses(), self::TRIAL_ID));
    }

    /**
     * Address for logs and the backend, without a password.
     */
    public static function name(string $address): string
    {
        $parts = parse_url($address);
        if (!\is_array($parts) || !isset($parts['host'])) {
            return '?';
        }

        return ($parts['scheme'] ?? 'http') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * @param array<string, string|null> $requests address => id, null or empty for all pages
     *
     * @return array<string, array{state: string, status: int, varnish: bool}>
     */
    private function send(array $requests): array
    {
        if ($requests === []) {
            return [];
        }
        $client = $this->guzzleFactory->createClient();
        $promises = [];
        $answers = [];
        foreach ($requests as $address => $cacheId) {
            $answers[$address] = ['state' => self::UNREACHABLE, 'status' => 0, 'varnish' => false];
            try {
                $promises[$address] = $client->requestAsync('BAN', $address, [
                    'headers' => ['User-Agent' => 'nuevo5'] + ($cacheId !== null && $cacheId !== '' ? ['x-shopware-invalidates' => $cacheId] : []),
                    'connect_timeout' => self::CONNECT_TIMEOUT,
                    'timeout' => self::TIMEOUT,
                    'http_errors' => false,
                    // A redirect leads past the cache server, e.g. to HTTPS
                    'allow_redirects' => false,
                    // Never through a proxy for outgoing connections
                    'proxy' => '',
                ]);
            } catch (Throwable) {
                // Not a web address
            }
        }
        foreach (Utils::settle($promises)->wait() as $address => $result) {
            $response = $result['value'] ?? null;
            if ($response instanceof ResponseInterface) {
                $answers[$address] = [
                    'state' => self::state($response->getStatusCode()),
                    'status' => $response->getStatusCode(),
                    'varnish' => $response->hasHeader('X-Varnish'),
                ];
            }
        }

        return $answers;
    }

    private function now(): float
    {
        return $this->clock !== null ? ($this->clock)() : microtime(true);
    }

    private static function state(int $status): string
    {
        return match (true) {
            $status >= 200 && $status < 300 => self::OK,
            \in_array($status, [401, 403, 405], true) => self::REFUSED,
            default => self::UNEXPECTED,
        };
    }
}
