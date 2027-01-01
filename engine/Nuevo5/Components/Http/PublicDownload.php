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

namespace Nuevo5\Components\Http;

use Closure;

/**
 * Downloads a file from an address that was given to the shop, without requests into the network of the shop:
 * - only http and https, also after a redirect;
 * - the host is resolved before every request, every address must be public, and curl connects to the checked address
 *   ({@see PublicAddress}), to the port of HTTP, HTTPS or one above 1023. Exceptions only as "host:port" from the
 *   configuration;
 * - redirects are followed by hand, each checked as above;
 * - time limits, and a size limit counted while receiving.
 */
final class PublicDownload
{
    public const MAX_URL_LENGTH = 2000;

    /**
     * Less than one byte per second for this time ends a download without a total time limit
     */
    private const STALLED_SECONDS = 60;

    private readonly PublicAddress $publicAddress;

    /**
     * @param (Closure(string): list<string>)|null $resolver      addresses of a host name (tests); default: the resolver
     *                                                            of the system
     * @param array<mixed>                         $internalHosts "host:port" in the own network
     * @param int                                  $timeout       seconds for the whole download, 0: no limit while data arrive
     */
    public function __construct(
        ?Closure $resolver = null,
        private readonly array $internalHosts = [],
        private readonly bool $allowCredentials = false,
        private readonly int $maxRedirects = 3,
        private readonly int $connectTimeout = 5,
        private readonly int $timeout = 20,
        private readonly string $userAgent = 'nuevo5',
        private readonly string $accept = '*/*',
    ) {
        $this->publicAddress = new PublicAddress($resolver);
    }

    /**
     * Whether the address is one with http or https and a host, and with a user name or password only if they are allowed.
     */
    public static function isUrl(string $url, bool $allowCredentials = false): bool
    {
        if (\strlen($url) > self::MAX_URL_LENGTH || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return false;
        }
        $parts = parse_url($url);

        return \is_array($parts) && isset($parts['scheme'], $parts['host']) && $parts['host'] !== ''
            && \in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && ($allowCredentials || (!isset($parts['user']) && !isset($parts['pass'])));
    }

    /**
     * Downloads $url into $target. Errors: "url", "host" (not resolvable, not public or a port that is not
     * allowed, the answer does not say which), "redirects", "size", "download" (network, time limit, HTTP status without content).
     *
     * @param int|null $maxBytes null: no limit
     *
     * @return array{error: string}|array{url: string, contentType: string|null, size: int}
     */
    public function download(string $url, string $target, ?int $maxBytes = null): array
    {
        for ($redirect = 0;; ++$redirect) {
            $parts = parse_url($url);
            if (!self::isUrl($url, $this->allowCredentials) || !\is_array($parts) || !isset($parts['scheme'], $parts['host']) || $url === '') {
                return ['error' => 'url'];
            }
            $port = $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80);
            $ips = $this->addresses($parts['host'], $port);
            if ($ips === []) {
                return ['error' => 'host'];
            }

            $result = ['error' => 'download'];
            foreach ($ips as $ip) {
                $result = $this->request($url, $port, $ip, $target, $maxBytes);
                // Not reachable at this address, e.g. IPv6 without a route: the next one
                if (($result['error'] ?? '') !== 'connect') {
                    break;
                }
                $result = ['error' => 'download'];
            }
            if (isset($result['error'])) {
                return ['error' => $result['error']];
            }
            if (\in_array($result['status'], [301, 302, 303, 307, 308], true) && $result['location'] !== null) {
                if ($redirect >= $this->maxRedirects) {
                    return ['error' => 'redirects'];
                }
                $url = self::absolute($result['location'], $url);
                continue;
            }
            if ($result['status'] !== 200) {
                return ['error' => 'download'];
            }

            return ['url' => $url, 'contentType' => $result['contentType'], 'size' => $result['size']];
        }
    }

    /**
     * Address of a redirect, relative to the address before.
     */
    public static function absolute(string $location, string $base): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location) === 1) {
            return $location;
        }
        $parts = (array) parse_url($base);
        $origin = strtolower((string) ($parts['scheme'] ?? 'http')) . '://' . (string) ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($location, '//')) {
            return strtolower((string) ($parts['scheme'] ?? 'http')) . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $path = (string) ($parts['path'] ?? '/');
        $directory = substr($path, 0, (int) strrpos($path, '/') + 1);

        return $origin . ($directory !== '' ? $directory : '/') . $location;
    }

    /**
     * @return list<string>
     */
    private function addresses(string $host, int $port): array
    {
        foreach ($this->internalHosts as $allowed) {
            if (\is_string($allowed) && strtolower($allowed) === strtolower($host) . ':' . $port) {
                return $this->publicAddress->resolve($host);
            }
        }

        return PublicAddress::isPort($port, true) ? $this->publicAddress->addresses($host) : [];
    }

    /**
     * One request to the checked address, without following redirects.
     *
     * @param non-empty-string $url
     *
     * @return array{error: string}|array{status: int, location: string|null, contentType: string|null, size: int}
     */
    private function request(string $url, int $port, string $ip, string $target, ?int $maxBytes): array
    {
        $file = fopen($target, 'wb');
        if ($file === false) {
            return ['error' => 'download'];
        }
        $size = 0;
        $tooLarge = false;
        $location = null;
        $handle = curl_init();
        curl_setopt_array($handle, PublicAddress::connectTo($ip, $port) + [
            \CURLOPT_URL => $url,
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTP | \CURLPROTO_HTTPS,
            \CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            \CURLOPT_TIMEOUT => $this->timeout,
            \CURLOPT_LOW_SPEED_LIMIT => 1,
            \CURLOPT_LOW_SPEED_TIME => self::STALLED_SECONDS,
            \CURLOPT_SSL_VERIFYPEER => true,
            \CURLOPT_SSL_VERIFYHOST => 2,
            \CURLOPT_USERAGENT => $this->userAgent,
            \CURLOPT_HTTPHEADER => ['Accept: ' . $this->accept],
            \CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$location): int {
                if (stripos($line, 'location:') === 0) {
                    $location = trim(substr($line, 9));
                }

                return \strlen($line);
            },
            \CURLOPT_WRITEFUNCTION => static function ($handle, string $data) use (&$size, &$tooLarge, $file, $maxBytes): int {
                $size += \strlen($data);
                if ($maxBytes !== null && $size > $maxBytes) {
                    $tooLarge = true;

                    // Fewer bytes than received abort the transfer
                    return 0;
                }

                return (int) fwrite($file, $data);
            },
        ]);
        $done = curl_exec($handle);
        $status = (int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE);
        $contentType = curl_getinfo($handle, \CURLINFO_CONTENT_TYPE);
        $isConnected = (float) curl_getinfo($handle, \CURLINFO_CONNECT_TIME) > 0;
        fclose($file);

        if ($tooLarge) {
            return ['error' => 'size'];
        }
        if ($done === false) {
            return ['error' => $isConnected ? 'download' : 'connect'];
        }

        return ['status' => $status, 'location' => $location !== '' ? $location : null, 'contentType' => \is_string($contentType) ? $contentType : null, 'size' => $size];
    }
}
