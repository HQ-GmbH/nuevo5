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

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;

/**
 * What a server in front of the shop says about the address of the request, as it was sent. The HTTP cache removes and
 * replaces these headers, so it calls {@see self::remember()} before.
 *
 * Only for hints in the system check and to avoid a redirect without end.
 */
final class ProxyHeaders
{
    private const ATTRIBUTE = '_nuevo5_proxy_headers';

    private const HEADERS = ['Forwarded', 'X-Forwarded-For', 'X-Forwarded-Host', 'X-Forwarded-Proto'];

    private function __construct(
        /**
         * "proto" of the header Forwarded
         */
        public readonly ?string $forwardedProtocol,
        /**
         * X-Forwarded-Proto
         */
        public readonly ?string $protocol,
        /**
         * X-Forwarded-Host
         */
        public readonly ?string $host,
        /**
         * The shop evaluates X-Forwarded-Host of this server
         */
        public readonly bool $isHostTrusted,
        /**
         * The request came through another server, "trustedproxies" (config.php) is empty, and the web server has not
         * already put the address of the visitor in place
         */
        public readonly bool $isProxyUnknown,
    ) {
    }

    public static function remember(Request $request): void
    {
        $request->attributes->set(self::ATTRIBUTE, self::read($request));
    }

    /**
     * For a request made from another one
     */
    public static function copy(Request $from, Request $to): void
    {
        $to->attributes->set(self::ATTRIBUTE, self::of($from));
    }

    public static function of(Request $request): self
    {
        $remembered = $request->attributes->get(self::ATTRIBUTE);

        return $remembered instanceof self ? $remembered : self::read($request);
    }

    /**
     * Whether X-Forwarded-Host counts: sent by a server of "trustedproxies" and named in "trustedheaderset" (config.php).
     */
    public static function isHostTrusted(Request $request): bool
    {
        return $request->isFromTrustedProxy() && (Request::getTrustedHeaderSet() & Request::HEADER_X_FORWARDED_HOST) !== 0;
    }

    private static function read(Request $request): self
    {
        $forwarded = $request->headers->get('Forwarded');
        $protocol = null;
        if ($forwarded !== null) {
            // The first server is the one the browser talks to
            $first = HeaderUtils::split($forwarded, ',;=')[0] ?? [];
            $protocol = HeaderUtils::combine($first)['proto'] ?? null;
        }

        $protocol = \is_string($protocol) ? strtolower($protocol) : null;

        return new self(
            $protocol,
            self::value($request, 'X-Forwarded-Proto'),
            self::value($request, 'X-Forwarded-Host'),
            self::isHostTrusted($request),
            Request::getTrustedProxies() === []
                && array_filter(self::HEADERS, $request->headers->has(...)) !== []
                && !self::isAppliedByWebserver($request, $protocol),
        );
    }

    /**
     * The web server has already evaluated the headers, e.g. nginx with "realip": address, host and encryption of the
     * request are those of the visitor. The first address is the visitor; the last one can be a second server in front,
     * e.g. Varnish behind nginx.
     */
    private static function isAppliedByWebserver(Request $request, ?string $forwardedProtocol): bool
    {
        $address = @inet_pton((string) $request->server->get('REMOTE_ADDR'));
        $visitor = @inet_pton(trim(explode(',', (string) $request->headers->get('X-Forwarded-For'))[0]));
        $scheme = $request->isSecure() ? 'https' : 'http';
        $host = strtolower((string) $request->server->get('HTTP_HOST'));

        return $address !== false
            && $address === $visitor
            && (self::value($request, 'X-Forwarded-Host') ?? $host) === $host
            && (self::value($request, 'X-Forwarded-Proto') ?? $scheme) === $scheme
            && ($forwardedProtocol ?? $scheme) === $scheme;
    }

    private static function value(Request $request, string $name): ?string
    {
        $value = strtolower(trim((string) $request->headers->get($name)));

        return $value === '' ? null : $value;
    }
}
