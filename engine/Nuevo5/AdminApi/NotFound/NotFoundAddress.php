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

namespace Nuevo5\AdminApi\NotFound;

/**
 * Address of a page that was not found, reduced to what the operator needs: no unknown parameters, no part of the path
 * that looks like a mail address, an IP address, a phone number, a search term or a key. Typical requests of programs
 * that look for weak spots are no pages of a shop and give no address at all.
 *
 * A name in an address ("/max-mustermann") cannot be recognised.
 */
final class NotFoundAddress
{
    public const MAX_LENGTH = 255;

    /**
     * Stands for a part that was removed
     */
    public const REMOVED = '***';

    /**
     * Parameters of the shop that lead to a page, with the values that are kept
     */
    private const PARAMETERS = [
        'sViewport' => '/^[A-Za-z_]{1,40}$/D',
        'sAction' => '/^[A-Za-z_]{1,40}$/D',
        'sArticle' => '/^\d{1,10}$/D',
        'sCategory' => '/^\d{1,10}$/D',
        'sSupplier' => '/^\d{1,10}$/D',
        'sCustom' => '/^\d{1,10}$/D',
    ];

    /**
     * What follows one of these parts of the path is a value of a person or a key
     */
    private const KEYS = '/^s?(?:e-?mail|mail|q|query|(?:ajax_)?search|suche|term|hash|token|key|code|session|session-?id|sid|password|passwort|user|userid|customer|kunde|name|firstname|lastname|phone|telefon|address|adresse|partner|voucher|coupon|iban|(?:payer|payment|transaction|unique|order)-?id|order-?number|bestellnummer)$/iD';

    /**
     * Pages of a single visitor: only the name of the page is kept
     */
    private const PERSONAL = ['account', 'address', 'checkout', 'register', 'registerfc', 'newsletter', 'note', 'search', 'ajax_search', 'compare', 'forms', 'ticket', 'tellafriend', 'tracking'];

    private const PRIVATE_PART = '/@
        |\b\d{1,3}(?:\.\d{1,3}){3}\b            # IPv4
        |(?:[0-9a-f]{0,4}:){3,}                  # IPv6
        |(?<!\d)0\d{9,14}(?!\d)|\+\d[\d ()-]{8,} # phone number
        |[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-    # UUID
        |[0-9a-f]{24,}
        |(?=[a-z]*\d)(?=\d*[a-z])[a-z0-9]{20,}
        |=                                       # key and value
        /xi';

    private const NOISE = '~(?:^|/)\.|\.\.|[<>"\'`\\\\{}|^\x00-\x1f\x7f]
        |\.(?:php\d?|phtml|phar|asp|aspx|jsp|jspx|cgi|pl|sh|exe|dll|env|sql|bak|old|swp|zip|tar|tgz|gz|rar|7z|ini|conf|log|ya?ml)(?:/|$)
        |(?:^|/)(?:wp-[a-z]+|wordpress|cgi-bin|phpmyadmin|pma|vendor|node_modules|actuator|_ignition|boaform|hnap1)(?:/|$)
        |\bunion\b.*\bselect\b|\bselect\b.*\bfrom\b~xi';

    private function __construct(public readonly string $path, public readonly string $parameters)
    {
    }

    /**
     * @param string                   $path  as in the request, without the address of the shop
     * @param array<int|string, mixed> $query
     *
     * @return self|null null: nothing worth keeping
     */
    public static function of(string $path, array $query = []): ?self
    {
        $path = self::path($path);
        if ($path === null) {
            return null;
        }
        $parameters = [];
        foreach (self::PARAMETERS as $name => $pattern) {
            $value = $query[$name] ?? null;
            if (\is_string($value) && preg_match($pattern, $value) === 1) {
                $parameters[$name] = $value;
            }
        }
        if ($path === '' && $parameters === []) {
            return null;
        }

        return new self($path, http_build_query($parameters));
    }

    /**
     * Page with the link: a path of the same shop as "/path", a page of another site with its host.
     */
    public static function referer(mixed $referer, string $ownHost, string $basePath = ''): ?string
    {
        if (!\is_string($referer) || \strlen($referer) > 2000 || preg_match('/^[\x21-\x7e]+$/D', $referer) !== 1) {
            return null;
        }
        $parts = parse_url($referer);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        // A name with a dot and letters at the end: an IP address is personal data
        if (!\is_array($parts) || !\in_array($scheme, ['http', 'https'], true) || ($host !== strtolower($ownHost) && preg_match('/^(?=.{4,120}$)(?:[a-z0-9-]+\.)+[a-z][a-z0-9-]*$/D', $host) !== 1)) {
            return null;
        }
        $path = (string) ($parts['path'] ?? '');
        $own = $host === strtolower($ownHost);
        if ($own && $basePath !== '' && str_starts_with($path . '/', $basePath . '/')) {
            $path = substr($path, \strlen($basePath));
        }
        $prefix = $own ? '/' : $scheme . '://' . $host . '/';

        return $prefix . (self::path($path, self::MAX_LENGTH - \strlen($prefix)) ?? '');
    }

    public function hash(int $shopId): string
    {
        // The shop finds its addresses without regard to capital letters
        return substr(hash('sha256', $shopId . "\n" . strtolower($this->path) . "\n" . $this->parameters), 0, 40);
    }

    public static function isRemoved(string $path): bool
    {
        return str_contains($path, self::REMOVED);
    }

    private static function path(string $path, int $maxLength = self::MAX_LENGTH): ?string
    {
        $path = (string) preg_replace('~/{2,}~', '/', ltrim($path, '/'));
        // A browser sends other letters encoded
        if (\strlen($path) > $maxLength || preg_match('/^[\x21-\x7e]*$/D', $path) !== 1) {
            return null;
        }
        $decoded = self::decode($path);
        if (!mb_check_encoding($decoded, 'UTF-8') || preg_match(self::NOISE, $decoded) === 1) {
            return null;
        }
        $parts = explode('/', $path);
        $personal = \in_array(strtolower(self::decode($parts[0])), self::PERSONAL, true);
        $kept = [];
        $afterKey = false;
        foreach ($parts as $index => $part) {
            $plain = self::decode($part);
            if ($part === '') {
                $kept[] = '';
                continue;
            }
            if ($personal && ($index > 1 || $afterKey)) {
                $kept[] = self::REMOVED;
                break;
            }
            // An encoded slash hides several parts
            $kept[] = $afterKey || str_contains($plain, '/') || preg_match(self::PRIVATE_PART, $plain) === 1 ? self::REMOVED : $part;
            $afterKey = preg_match(self::KEYS, $plain) === 1;
        }

        return implode('/', $kept);
    }

    /**
     * Also what is encoded twice.
     */
    private static function decode(string $value): string
    {
        for ($round = 0; $round < 3; ++$round) {
            $decoded = rawurldecode($value);
            if ($decoded === $value) {
                break;
            }
            $value = $decoded;
        }

        return $value;
    }
}
