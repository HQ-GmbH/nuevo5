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

namespace Nuevo5\AdminApi\Webhook;

use Nuevo5\Components\Http\PublicAddress;

/**
 * Checks where a webhook may send to: only https, port 443 or above 1023, only addresses on the internet. The operator
 * can allow targets of the own network in config.php ("nuevo5_webhooks" => ["allow_internal" => ["erp.local:8080"]]),
 * there also http. The backend cannot: with it, a user could scan the network of the shop.
 */
final class WebhookTarget
{
    public const MAX_LENGTH = 500;

    /**
     * Strict, so that this check and curl understand the same host: ASCII, no user name, no fragment
     */
    private const URL = '~^(https?)://(\[[0-9a-f:.]{2,45}\]|[a-z0-9](?:[a-z0-9._-]{0,251}[a-z0-9])?)(?::([1-9][0-9]{0,4}))?(?:[/?][!$-\[\]-\~]*)?$~iD';

    /**
     * @param array<mixed> $allowInternal "host:port"
     */
    public function __construct(private readonly PublicAddress $addresses, private readonly array $allowInternal = [])
    {
    }

    /**
     * @return array{host: string, port: int, https: bool}|null null if the address is not valid
     */
    public static function parse(string $url): ?array
    {
        if (\strlen($url) > self::MAX_LENGTH || preg_match(self::URL, $url, $parts) !== 1) {
            return null;
        }
        $https = strtolower($parts[1]) === 'https';
        $port = ($parts[3] ?? '') !== '' ? (int) $parts[3] : ($https ? 443 : 80);

        return $port > 65535 ? null : ['host' => strtolower($parts[2]), 'port' => $port, 'https' => $https];
    }

    /**
     * Host and, if it is not the usual one, port: what lists show, because the rest of an address may hold a key.
     */
    public static function label(string $url): string
    {
        $parts = self::parse($url);

        return $parts === null ? '' : $parts['host'] . ($parts['port'] === ($parts['https'] ? 443 : 80) ? '' : ':' . $parts['port']);
    }

    /**
     * The address to connect to, or why there is none: "invalid", "https", "port", "host" (cannot be resolved or belongs
     * to an internal network; the answer does not say which).
     *
     * @return array{ip: string, port: int}|string
     */
    public function check(string $url): array|string
    {
        $parts = self::parse($url);
        if ($parts === null) {
            return 'invalid';
        }
        if ($this->isAllowed($parts['host'], $parts['port'])) {
            $ips = $this->addresses->resolve($parts['host']);
        } elseif (!$parts['https']) {
            return 'https';
        } elseif ($parts['port'] !== 443 && $parts['port'] < 1024) {
            return 'port';
        } else {
            $ips = $this->addresses->addresses($parts['host']);
        }

        return $ips === [] ? 'host' : ['ip' => $ips[0], 'port' => $parts['port']];
    }

    private function isAllowed(string $host, int $port): bool
    {
        foreach ($this->allowInternal as $allowed) {
            if (\is_string($allowed) && strtolower($allowed) === $host . ':' . $port) {
                return true;
            }
        }

        return false;
    }
}
