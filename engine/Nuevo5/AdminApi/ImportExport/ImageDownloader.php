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

namespace Nuevo5\AdminApi\ImportExport;

use Closure;

/**
 * Downloads an image from an external address for the article import (decision of the project lead 2026-12-20:
 * only with the basic setting "nuevo5ArticleImportImageUrls", default off).
 *
 * Protection against requests into the network of the shop (SSRF):
 * - only http and https, no user name or password in the address, no other protocols (also not after a redirect);
 * - the host is resolved before every request, every address must be public (no private, loopback, link-local,
 *   carrier-grade NAT, multicast, reserved or documentation ranges, also not hidden in IPv6 forms such as
 *   IPv4-mapped, NAT64, 6to4 or Teredo); curl connects to the checked address (CURLOPT_RESOLVE), so that the name
 *   cannot resolve differently in between (DNS rebinding), and does not use a proxy of the environment;
 * - redirects are followed by hand, at most {@see self::MAX_REDIRECTS}, each checked as above;
 * - time limits for connecting and the whole download, a size limit counted while receiving.
 *
 * The caller checks the real type of the content (UploadContentType, as the upload).
 */
final class ImageDownloader
{
    public const MAX_REDIRECTS = 3;

    public const CONNECT_TIMEOUT = 5;

    public const TIMEOUT = 20;

    public const MAX_URL_LENGTH = 2000;

    /**
     * Ranges of IPv4 addresses that are not reachable from the internet besides those PHP knows as private or
     * reserved: address => prefix length.
     */
    private const BLOCKED_V4 = [
        '0.0.0.0' => 8,
        '10.0.0.0' => 8,
        '100.64.0.0' => 10,
        '127.0.0.0' => 8,
        '169.254.0.0' => 16,
        '172.16.0.0' => 12,
        '192.0.0.0' => 24,
        '192.0.2.0' => 24,
        '192.168.0.0' => 16,
        '198.18.0.0' => 15,
        '198.51.100.0' => 24,
        '203.0.113.0' => 24,
        '224.0.0.0' => 4,
        '240.0.0.0' => 4,
    ];

    /**
     * @param (Closure(string): list<string>)|null $resolver addresses of a host name (tests); default: the resolver of
     *                                                       the system
     */
    public function __construct(private readonly ?Closure $resolver = null)
    {
    }

    /**
     * Error code for an address, or null: "image_url" (no http/https address, user name or password, too long).
     */
    public static function urlError(string $url): ?string
    {
        if (\strlen($url) > self::MAX_URL_LENGTH || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return 'image_url';
        }
        $parts = parse_url($url);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            return 'image_url';
        }
        if (!\in_array(strtolower($parts['scheme']), ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            return 'image_url';
        }

        return null;
    }

    /**
     * Whether an IP address is reachable from the internet (and may be requested).
     */
    public static function isPublic(string $ip): bool
    {
        if (filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            foreach (self::BLOCKED_V4 as $network => $prefix) {
                $mask = (-1 << (32 - $prefix)) & 0xFFFFFFFF;
                if ($long !== false && ($long & $mask) === ((int) ip2long($network) & $mask)) {
                    return false;
                }
            }

            return filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE | \FILTER_FLAG_GLOBAL_RANGE) !== false;
        }
        if (filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6) === false) {
            return false;
        }
        $packed = inet_pton($ip);
        if ($packed === false || \strlen($packed) !== 16) {
            return false;
        }
        // IPv4-mapped (::ffff:a.b.c.d): the IPv4 address counts
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            $v4 = inet_ntop(substr($packed, 12));

            return $v4 !== false && self::isPublic($v4);
        }
        $first = \ord($packed[0]);
        $second = \ord($packed[1]);
        if (str_starts_with($packed, str_repeat("\0", 12)) // ::, ::1, IPv4-compatible
            || $first === 0xFF // multicast
            || ($first & 0xFE) === 0xFC // unique local fc00::/7
            || ($first === 0xFE && ($second & 0xC0) === 0x80) // link-local fe80::/10
            || ($first === 0xFE && ($second & 0xC0) === 0xC0) // site-local fec0::/10
            || str_starts_with($packed, "\x00\x64\xff\x9b") // NAT64 64:ff9b::/96 and 64:ff9b:1::/48
            || str_starts_with($packed, "\x20\x02") // 6to4 2002::/16
            || str_starts_with($packed, "\x20\x01\x00\x00") // Teredo 2001::/32
            || str_starts_with($packed, "\x20\x01\x0d\xb8") // documentation 2001:db8::/32
            || str_starts_with($packed, "\x01\x00\x00\x00\x00\x00\x00\x00") // discard 100::/64
        ) {
            return false;
        }

        return filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE | \FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    /**
     * Checks a host: its addresses, all of them public; an empty list if it cannot be resolved or one address is not
     * public.
     *
     * @return list<string>
     */
    public function addresses(string $host): array
    {
        $host = strtolower(trim($host, '[]'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            return [];
        }
        $ips = filter_var($host, \FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolve($host);
        if ($ips === []) {
            return [];
        }
        foreach ($ips as $ip) {
            if (!self::isPublic($ip)) {
                return [];
            }
        }

        return $ips;
    }

    /**
     * Downloads $url into $target. Errors: "image_url", "image_host" (not resolvable or not public), "image_redirects",
     * "image_size", "image_download" (network, time limit, HTTP status other than 200).
     *
     * @return array{error: string}|array{url: string, contentType: string|null, size: int}
     */
    public function download(string $url, string $target, int $maxBytes): array
    {
        for ($redirect = 0;; ++$redirect) {
            $parts = parse_url($url);
            if (self::urlError($url) !== null || !\is_array($parts) || !isset($parts['scheme'], $parts['host']) || $url === '') {
                return ['error' => 'image_url'];
            }
            $scheme = strtolower($parts['scheme']);
            $host = $parts['host'];
            $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
            $ips = $this->addresses($host);
            if ($ips === []) {
                return ['error' => 'image_host'];
            }
            $ip = $ips[0];

            $result = $this->request($url, trim($host, '[]'), $port, $ip, $target, $maxBytes);
            if (isset($result['error'])) {
                return $result;
            }
            if (\in_array($result['status'], [301, 302, 303, 307, 308], true) && $result['location'] !== null) {
                if ($redirect >= self::MAX_REDIRECTS) {
                    return ['error' => 'image_redirects'];
                }
                $url = self::absolute($result['location'], $url);
                continue;
            }
            if ($result['status'] !== 200) {
                return ['error' => 'image_download'];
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
    private function resolve(string $host): array
    {
        if ($this->resolver !== null) {
            return ($this->resolver)($host);
        }
        $ips = [];
        $v4 = @gethostbynamel($host);
        foreach (\is_array($v4) ? $v4 : [] as $ip) {
            $ips[] = $ip;
        }
        $records = @dns_get_record($host, \DNS_AAAA);
        foreach (\is_array($records) ? $records : [] as $record) {
            if (\is_string($record['ipv6'] ?? null)) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * One request to the checked address, without following redirects.
     *
     * @param non-empty-string $url
     *
     * @return array{error: string}|array{status: int, location: string|null, contentType: string|null, size: int}
     */
    private function request(string $url, string $host, int $port, string $ip, string $target, int $maxBytes): array
    {
        $file = fopen($target, 'wb');
        if ($file === false) {
            return ['error' => 'image_download'];
        }
        $size = 0;
        $tooLarge = false;
        $location = null;
        $handle = curl_init();
        curl_setopt_array($handle, [
            \CURLOPT_URL => $url,
            \CURLOPT_RESOLVE => [$host . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTP | \CURLPROTO_HTTPS,
            \CURLOPT_NOPROXY => '*',
            \CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            \CURLOPT_TIMEOUT => self::TIMEOUT,
            \CURLOPT_SSL_VERIFYPEER => true,
            \CURLOPT_SSL_VERIFYHOST => 2,
            \CURLOPT_USERAGENT => 'nuevo5 article import',
            \CURLOPT_HTTPHEADER => ['Accept: image/*'],
            \CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$location): int {
                if (stripos($line, 'location:') === 0) {
                    $location = trim(substr($line, 9));
                }

                return \strlen($line);
            },
            \CURLOPT_WRITEFUNCTION => static function ($handle, string $data) use (&$size, &$tooLarge, $file, $maxBytes): int {
                $size += \strlen($data);
                if ($size > $maxBytes) {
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
        curl_close($handle);
        fclose($file);

        if ($tooLarge) {
            return ['error' => 'image_size'];
        }
        if ($done === false) {
            return ['error' => 'image_download'];
        }

        return ['status' => $status, 'location' => $location !== '' ? $location : null, 'contentType' => \is_string($contentType) ? $contentType : null, 'size' => $size];
    }
}
