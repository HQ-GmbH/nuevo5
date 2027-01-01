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
 * Protection against requests into the network of the shop (SSRF): only addresses that are reachable from the internet.
 *
 * - The host is resolved before every request, every address must be public (no private, loopback, link-local,
 *   carrier-grade NAT, multicast, reserved or documentation ranges, also not hidden in IPv6 forms such as IPv4-mapped,
 *   NAT64, 6to4 or Teredo).
 * - The connection goes to the checked address ({@see self::connectTo()}), whatever the name resolves to by then (DNS
 *   rebinding), and past any proxy of the environment.
 *
 * Redirects are not followed; who follows them checks every new address.
 */
final class PublicAddress
{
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
        '192.88.99.0' => 24,
        '192.168.0.0' => 16,
        '198.18.0.0' => 15,
        '198.51.100.0' => 24,
        '203.0.113.0' => 24,
        '224.0.0.0' => 4,
        '240.0.0.0' => 4,
    ];

    /**
     * IPv6: the only range with addresses of the internet, and the parts of it that are none: protocols (with Teredo),
     * documentation, 6to4. Everything else is not assigned, belongs to the own network or hides an IPv4 address.
     */
    private const GLOBAL_V6 = ['2000::', 3];
    private const BLOCKED_V6 = ['2001::' => 23, '2001:db8::' => 32, '2002::' => 16, '3fff::' => 20];

    /**
     * @param (Closure(string): list<string>)|null $resolver addresses of a host name (tests); default: the resolver of
     *                                                       the system
     */
    public function __construct(private readonly ?Closure $resolver = null)
    {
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
        if (!self::isInRange($packed, ...self::GLOBAL_V6)) {
            return false;
        }
        foreach (self::BLOCKED_V6 as $network => $prefix) {
            if (self::isInRange($packed, $network, $prefix)) {
                return false;
            }
        }

        return filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE | \FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    /**
     * Whether the shop may connect to this port of a public address: that of HTTPS or one a service without special
     * rights can use, never those of mail, remote access and other services of a server.
     *
     * @param bool $http also the port of HTTP
     */
    public static function isPort(int $port, bool $http = false): bool
    {
        return $port === 443 || ($http && $port === 80) || ($port >= 1024 && $port <= 65535);
    }

    /**
     * Options for curl: connect to this address and to no other one.
     *
     * @return array<int, mixed>
     */
    public static function connectTo(string $ip, int $port): array
    {
        return [
            // Without host and port in front it applies to every name, in whatever way curl writes it
            \CURLOPT_CONNECT_TO => ['::' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip) . ':' . $port],
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_PROXY => '',
            \CURLOPT_NOPROXY => '*',
        ];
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
        $ips = $this->resolve($host);
        foreach ($ips as $ip) {
            if (!self::isPublic($ip)) {
                return [];
            }
        }

        return $ips;
    }

    /**
     * Addresses of a host without any check, only for targets the operator has allowed in config.php.
     *
     * @return list<string>
     */
    public function resolve(string $host): array
    {
        $host = trim($host, '[]');
        if (filter_var($host, \FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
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
     * @param string $packed 16 bytes of inet_pton()
     */
    private static function isInRange(string $packed, string $network, int $prefix): bool
    {
        $bytes = intdiv($prefix, 8);
        $mask = (0xFF << (8 - $prefix % 8)) & 0xFF;
        $start = (string) inet_pton($network);

        return strncmp($packed, $start, $bytes) === 0 && ((\ord($packed[$bytes]) ^ \ord($start[$bytes])) & $mask) === 0;
    }
}
