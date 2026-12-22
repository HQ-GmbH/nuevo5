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

/**
 * Where a shop is reachable, as Shopware\Models\Shop\Repository::getActiveByRequest() finds it: first by the host and
 * the beginning of the path (virtual path), then by an alias host. Without a virtual path a shop is at the root of its
 * host; only one shop per host can be.
 *
 * @phpstan-type Conflict array{field: 'host'|'baseUrl'|'aliases', code: 'address_taken'|'host_is_alias'|'alias_taken', shop: ShopData, value: string}
 */
final class ShopAddress
{
    private const HOST = '/^(?=[^:]{1,253}(?::|$))[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*(?::[1-9][0-9]{0,4})?$/D';

    private const PATH = '/^(?:\/(?!\.{1,2}(?:\/|$))[A-Za-z0-9._~-]+)+$/D';

    /**
     * Host name in ASCII letters, optionally with a port.
     */
    public static function isHost(string $value): bool
    {
        return preg_match(self::HOST, $value) === 1;
    }

    public static function isPath(string $value): bool
    {
        return preg_match(self::PATH, $value) === 1;
    }

    /**
     * Public address, null without a host. A language shop without a virtual path of its own has the address of its main
     * shop: customers get there with the language selection only.
     */
    public static function url(ShopData $shop, ?ShopData $main): ?string
    {
        $owner = $main ?? $shop;
        if ($owner->host === '') {
            return null;
        }

        return ($owner->secure ? 'https://' : 'http://') . $owner->host . self::path($shop, $owner) . '/';
    }

    /**
     * Beginning of all paths of a shop without a slash at the end; empty: the root of the host.
     *
     * @param ShopData $owner the main shop of a language shop, else the shop itself
     */
    public static function path(ShopData $shop, ShopData $owner): string
    {
        return $shop->baseUrl !== '' ? $shop->baseUrl : $owner->basePath;
    }

    /**
     * @param array<int, ShopData> $shops as they are after the change, by ID
     * @param int                  $id    the changed shop; its language shops change with it
     *
     * @return Conflict|null with an active shop
     */
    public static function conflict(array $shops, int $id): ?array
    {
        $changed = array_filter($shops, static fn (ShopData $shop): bool => $shop->active && ($shop->id === $id || $shop->mainId === $id));
        foreach ($changed as $shop) {
            $key = self::key($shop, $shops);
            foreach ($key !== null ? $shops : [] as $other) {
                if ($other->id !== $shop->id && $other->active && self::key($other, $shops) === $key) {
                    return ['field' => $shop->id === $id && $shop->baseUrl !== '' ? 'baseUrl' : 'host', 'code' => 'address_taken', 'shop' => $other, 'value' => (string) self::url($shop, self::main($shop, $shops))];
                }
            }
        }
        $own = $changed[$id] ?? null;
        if ($own === null || $own->mainId !== null) {
            return null;
        }
        foreach ($shops as $other) {
            if ($other->id === $id || !$other->active || $other->mainId !== null) {
                continue;
            }
            // The database compares without regard to upper and lower case
            $aliases = array_map(strtolower(...), $other->aliases);
            if ($own->host !== '' && \in_array(strtolower($own->host), $aliases, true)) {
                return ['field' => 'host', 'code' => 'host_is_alias', 'shop' => $other, 'value' => $own->host];
            }
            foreach ($own->aliases as $alias) {
                if (strcasecmp($alias, $other->host) === 0 || \in_array(strtolower($alias), $aliases, true)) {
                    return ['field' => 'aliases', 'code' => 'alias_taken', 'shop' => $other, 'value' => $alias];
                }
            }
        }

        return null;
    }

    /**
     * Two active shops with the same key: only one of them is reachable. null: the shop has no address of its own.
     *
     * @param array<int, ShopData> $shops
     */
    private static function key(ShopData $shop, array $shops): ?string
    {
        $owner = self::main($shop, $shops) ?? $shop;
        $path = self::path($shop, $owner);
        $isRoot = $path === $owner->basePath;
        if ($owner->host === '' || ($isRoot && $shop->mainId !== null)) {
            return null;
        }

        return strtolower($owner->host) . '|' . ($isRoot ? '' : $path);
    }

    /**
     * @param array<int, ShopData> $shops
     */
    private static function main(ShopData $shop, array $shops): ?ShopData
    {
        return $shop->mainId !== null ? $shops[$shop->mainId] ?? null : null;
    }
}
