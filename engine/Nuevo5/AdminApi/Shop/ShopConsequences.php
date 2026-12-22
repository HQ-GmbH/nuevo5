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

namespace Nuevo5\AdminApi\Shop;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Symfony\Component\HttpFoundation\Request;

/**
 * What applies after a change of a shop, shown to the user before it is saved: the endpoint answers 409 (code
 * "confirm_changes") until the body says "confirmed": true. Critical changes can make the shop or the backend
 * unreachable under the address in use; they need the password as well.
 *
 * @phpstan-type Consequence array{type: string, critical: bool, from: string|null, to: string|null, count: int, names: list<string>}
 */
final class ShopConsequences
{
    public const CODE = 'confirm_changes';

    public function __construct(private readonly Connection $connection, private readonly ShopReader $reader)
    {
    }

    /**
     * @param list<Consequence> $consequences
     */
    public static function assertConfirmed(array $consequences, bool $confirmed): void
    {
        if ($consequences !== [] && !$confirmed) {
            throw new ProblemException(409, 'Conflict', 'The change affects what customers can reach. Send "confirmed": true to save it.', extensions: ['code' => self::CODE, 'consequences' => $consequences]);
        }
    }

    /**
     * @param list<Consequence> $consequences
     */
    public static function areCritical(array $consequences): bool
    {
        return \in_array(true, array_column($consequences, 'critical'), true);
    }

    /**
     * @param array<int, ShopData> $shops   as they are before the change
     * @param Request              $request tells under which address the backend is in use
     *
     * @return list<Consequence>
     */
    public function find(?ShopData $old, ShopData $new, array $shops, Request $request): array
    {
        $languageShops = $old === null ? [] : array_filter($shops, static fn (ShopData $shop): bool => $shop->mainId === $old->id);
        $activeLanguageShops = array_filter($languageShops, static fn (ShopData $shop): bool => $shop->active);
        $main = $shops[(int) $new->mainId] ?? null;
        $found = $old !== null && $old->mainId !== $new->mainId ? $this->relation($old, $new, $shops, $languageShops) : [];
        if (!$new->active && !($old->active ?? false) && $activeLanguageShops === []) {
            return $found;
        }
        if ($old === null) {
            array_push($found, self::entry('activated', false, null, ShopAddress::url($new, $main)));
        } else {
            array_push($found, ...self::address($old, $new, $shops[(int) $old->mainId] ?? null, $activeLanguageShops, $request));
            array_push($found, ...$this->offer($old, $new));
            if ($old->active !== $new->active) {
                $found[] = $new->active
                    ? self::entry('activated', false, null, ShopAddress::url($new, $main))
                    : self::entry('deactivated', true, ShopAddress::url($old, $shops[(int) $old->mainId] ?? null), $main?->name, self::names($activeLanguageShops));
            }
        }
        array_push($found, ...$this->path($old, $new, $main, $shops, $request));

        return $found;
    }

    /**
     * Main shop becomes a language shop, the reverse, or a language shop gets another main shop.
     *
     * @param array<int, ShopData> $shops
     * @param array<int, ShopData> $languageShops of the changed shop
     *
     * @return list<Consequence>
     */
    private function relation(ShopData $old, ShopData $new, array $shops, array $languageShops): array
    {
        $oldMain = $shops[(int) $old->mainId]->name ?? null;
        $newMain = $shops[(int) $new->mainId]->name ?? null;
        $customers = $old->mainId === null ? (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user WHERE subshopID = ?', [(int) $old->id]) : 0;
        $found = [self::entry($old->mainId === null ? 'becomes_language_shop' : ($new->mainId === null ? 'becomes_main_shop' : 'main_shop'), true, $oldMain, $newMain, count: $customers)];
        if ($languageShops !== []) {
            $found[] = self::entry('language_shops_moved', true, $old->name, $newMain, self::names($languageShops));
        }

        return $found;
    }

    /**
     * @param ShopData|null        $oldMain       main shop of a language shop: its host and path are those of the language shop
     * @param array<int, ShopData> $languageShops active ones of the changed shop
     *
     * @return list<Consequence>
     */
    private static function address(ShopData $old, ShopData $new, ?ShopData $oldMain, array $languageShops, Request $request): array
    {
        $found = [];
        if ($new->mainId === null) {
            $owner = $oldMain ?? $old;
            if ($owner->host !== $new->host) {
                $found[] = self::entry('host', true, $owner->host, $new->host);
            }
            if ($owner->basePath !== $new->basePath) {
                $found[] = self::entry('base_path', true, $owner->basePath, $new->basePath);
            }
            if ($old->mainId === null) {
                if ($old->secure !== $new->secure) {
                    $found[] = self::entry($new->secure ? 'ssl_on' : 'ssl_off', true, null, $new->host);
                }
                $removed = array_values(array_diff($old->aliases, $new->aliases, [$new->host]));
                if ($removed !== []) {
                    $found[] = self::entry('aliases_removed', true, null, null, $removed);
                }
            }
        }
        $addressChanged = $found !== [];
        if ($addressChanged && $languageShops !== [] && $old->mainId === null) {
            $found[] = self::entry('language_shops', true, null, null, self::names($languageShops));
        }
        if ($old->baseUrl !== $new->baseUrl) {
            $found[] = self::entry('base_url', true, $old->baseUrl, $new->baseUrl);
        }
        // Also if the shop leaves its host by becoming a language shop
        if ($old->mainId === null && strcasecmp($old->host, $request->getHttpHost()) === 0 && ($new->mainId !== null || $old->host !== $new->host)) {
            $found[] = self::entry('current_host', true, $old->host, $new->mainId === null ? $new->host : null);
        }
        if ($addressChanged && $old->default) {
            $found[] = self::entry('default_shop', true);
        }

        return $found;
    }

    /**
     * What customers see and pay.
     *
     * @return list<Consequence>
     */
    private function offer(ShopData $old, ShopData $new): array
    {
        $found = [];
        foreach ([
            ['category', 'category', $old->categoryId, $new->categoryId],
            ['locale', 'locale', $old->localeId, $new->localeId],
            ['currency', 'currency', $old->currencyId, $new->currencyId],
            ['customer_group', 'customerGroup', $old->customerGroupId, $new->customerGroupId],
            ['template', 'template', $old->templateId, $new->templateId],
        ] as [$type, $record, $from, $to]) {
            if ($from !== $to && $to !== null && $from !== null) {
                $found[] = self::entry($type, false, $this->reader->name($record, $from), $this->reader->name($record, $to));
            }
        }
        if ($old->customerScope !== $new->customerScope && $old->mainId === null && $new->mainId === null) {
            $others = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user WHERE subshopID <> ? AND accountmode = 0', [(int) $old->id]);
            $found[] = self::entry($new->customerScope ? 'customer_scope_on' : 'customer_scope_off', false, count: $others);
        }

        return $found;
    }

    /**
     * Paths that work only with matching settings of the web server, or that hide existing pages.
     *
     * @param array<int, ShopData> $shops
     *
     * @return list<Consequence>
     */
    private function path(?ShopData $old, ShopData $new, ?ShopData $main, array $shops, Request $request): array
    {
        $found = [];
        $basePath = ($main ?? $new)->basePath;
        if ($main === null && $basePath !== $request->getBasePath() && $basePath !== $old?->basePath) {
            $found[] = self::entry('base_path_mismatch', $old !== null, $request->getBasePath(), $basePath);
        }
        if (!$new->active || $new->baseUrl === '' || ($old !== null && [$new->baseUrl, $new->active, $new->mainId, $new->host] === [$old->baseUrl, $old->active, $old->mainId, $old->host])) {
            return $found;
        }
        if ($basePath !== '' && $new->baseUrl !== $basePath && !str_starts_with($new->baseUrl, $basePath . '/')) {
            $found[] = self::entry('path_outside', false, $basePath, $new->baseUrl);
        }
        // The SEO URLs of a shop on the same host begin below its own path
        $host = strtolower(($main ?? $new)->host);
        $hidden = [];
        foreach ($shops as $shop) {
            $owner = $shops[(int) $shop->mainId] ?? $shop;
            $shopPath = ShopAddress::path($shop, $owner) . '/';
            if ($shop->id === $new->id || !$shop->active || strtolower($owner->host) !== $host || !str_starts_with($new->baseUrl, $shopPath)) {
                continue;
            }
            $path = trim(substr($new->baseUrl, \strlen($shopPath)), '/');
            array_push($hidden, ...$this->connection->fetchFirstColumn(
                'SELECT path FROM s_core_rewrite_urls WHERE subshopID = ? AND main = 1 AND (path = ? OR path LIKE ?) ORDER BY path LIMIT 5',
                [$shop->id, $path, addcslashes($path, '%_\\') . '/%']
            ));
        }
        if ($hidden !== []) {
            $found[] = self::entry('hidden_pages', false, null, $new->baseUrl, \array_slice(array_values(array_unique(array_map(strval(...), $hidden))), 0, 5));
        }

        return $found;
    }

    /**
     * @param array<int, ShopData> $shops
     *
     * @return list<string>
     */
    private static function names(array $shops): array
    {
        return array_values(array_map(static fn (ShopData $shop): string => $shop->name, $shops));
    }

    /**
     * @param list<string> $names
     *
     * @return Consequence
     */
    private static function entry(string $type, bool $critical, ?string $from = null, ?string $to = null, array $names = [], int $count = 0): array
    {
        return ['type' => $type, 'critical' => $critical, 'from' => $from, 'to' => $to, 'count' => $count, 'names' => $names];
    }
}
