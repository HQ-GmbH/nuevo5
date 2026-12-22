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

namespace Nuevo5\AdminApi\Maintenance;

use Enlight_Event_EventManager;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;
use Nuevo5\AdminApi\Http\ProblemException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;

/**
 * Calls pages of the own shops from the server, with time limits. Addresses of other hosts are never called, not even
 * as the target of a redirect.
 */
class PageRequests
{
    private const CONNECT_SECONDS = 5;
    private const SECONDS = 30;

    /**
     * Numbers of cURL: handshake failed, no certificate for this host, certificate not trusted
     */
    private const CERTIFICATE_ERRORS = [35, 51, 60];

    public function __construct(
        private readonly ClientInterface $client,
        private readonly Enlight_Event_EventManager $events,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Whether the server reaches the shop at all.
     *
     * @param list<string> $hosts own hosts, lower case
     *
     * @throws ProblemException 409 with the reason as code
     */
    public function check(string $url, array $hosts, ?int $languageShopId): void
    {
        $result = $this->send([$url], $hosts, $languageShopId, 1);
        if ($result['sent'] === 0) {
            throw self::stopped('shop_address');
        }
        if ($result['reasons'] !== []) {
            throw self::stopped($result['reasons'][0]);
        }
    }

    /**
     * Calls the pages and returns how many failed. If none of them can be reached, the server or the way to it has a
     * problem: the run stops instead of failing page by page.
     *
     * @param list<string> $urls
     * @param list<string> $hosts          own hosts, lower case
     * @param int|null     $languageShopId sent as cookie, as a language shop can share its address with the main shop
     *
     * @throws ProblemException 409 with the reason as code
     */
    public function warmUp(array $urls, array $hosts, ?int $languageShopId, int $concurrency): int
    {
        $result = $this->send($urls, $hosts, $languageShopId, $concurrency);
        $severe = array_values(array_intersect($result['reasons'], ['shop_unreachable', 'shop_certificate', 'shop_maintenance']));
        if ($severe !== [] && \count($severe) === $result['sent']) {
            throw self::stopped($severe[0]);
        }

        return \count($result['reasons']);
    }

    /**
     * @param list<string> $hosts
     */
    public static function isOwn(string|UriInterface $url, array $hosts): bool
    {
        $parts = parse_url((string) $url);

        return \is_array($parts)
            && \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !isset($parts['user'])
            && \in_array(strtolower($parts['host'] ?? ''), $hosts, true);
    }

    /**
     * @param list<string> $urls
     * @param list<string> $hosts
     *
     * @return array{sent: int, reasons: list<string>}
     */
    private function send(array $urls, array $hosts, ?int $languageShopId, int $concurrency): array
    {
        $headers = ['User-Agent' => 'nuevo5 cache warm-up'];
        if ($languageShopId !== null) {
            $headers['Cookie'] = 'shop=' . $languageShopId;
        }
        $requests = [];
        foreach ($urls as $url) {
            if (self::isOwn($url, $hosts)) {
                $requests[] = new Request('GET', $url, $headers);
            }
        }
        $reasons = [];
        (new Pool($this->client, $requests, [
            'concurrency' => $concurrency,
            'options' => [
                RequestOptions::CONNECT_TIMEOUT => self::CONNECT_SECONDS,
                RequestOptions::TIMEOUT => self::SECONDS,
                RequestOptions::ALLOW_REDIRECTS => [
                    'max' => 5,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => static function (RequestInterface $request, ResponseInterface $response, UriInterface $uri) use ($hosts): void {
                        if (!self::isOwn($uri, $hosts)) {
                            throw new ForeignRedirectException('The page redirects to another host.');
                        }
                    },
                ],
            ],
            'rejected' => function (mixed $reason, int $index) use (&$reasons, $requests): void {
                $code = self::reason($reason);
                $reasons[] = $code;
                $this->events->notify('Shopware_Components_CacheWarmer_ErrorOccured');
                $this->logger->warning('Warming up a page failed.', [
                    'url' => (string) $requests[$index]->getUri(),
                    'reason' => $code,
                    'status' => $reason instanceof RequestException ? $reason->getResponse()?->getStatusCode() : null,
                ]);
            },
        ]))->promise()->wait();

        return ['sent' => \count($requests), 'reasons' => $reasons];
    }

    private static function reason(mixed $reason): string
    {
        if ($reason instanceof ForeignRedirectException) {
            return 'shop_redirect';
        }
        $context = $reason instanceof RequestException || $reason instanceof ConnectException ? $reason->getHandlerContext() : [];
        if (\in_array($context['errno'] ?? null, self::CERTIFICATE_ERRORS, true)) {
            return 'shop_certificate';
        }
        $response = $reason instanceof RequestException ? $reason->getResponse() : null;

        return match ($response?->getStatusCode()) {
            null => 'shop_unreachable',
            401, 403 => 'shop_password',
            503 => 'shop_maintenance',
            default => 'shop_error',
        };
    }

    private static function stopped(string $reason): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'The server does not reach the pages of the shop.', extensions: ['code' => $reason]);
    }
}
