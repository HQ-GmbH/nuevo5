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

namespace Nuevo5\AdminApi\Shipping;

use Doctrine\DBAL\Connection;

/**
 * Which delivery countries and payment methods still have a shipping method. A customer can only order if an active
 * standard method is chosen for the country and for the payment method; otherwise the first active fallback method
 * applies, and without one the checkout stops.
 *
 * Conditions like weight, stock or own SQL depend on the basket and do not count here.
 *
 * @phpstan-type Method array{type: int, active: bool, shopId: int|null, customerGroupId: int|null, countryIds: list<int>, paymentIds: list<int>}
 * @phpstan-type Gap array{country: int, shop: int, group: int}
 * @phpstan-type Names array{countries: array<int, string>, payments: array<int, string>, shops: array<int, string>, groups: array<int, string>}
 */
class Coverage
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<int, Method> by id
     */
    public function methods(): array
    {
        $methods = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, type, active, multishopID, customergroupID FROM s_premium_dispatch ORDER BY id') as $row) {
            $methods[(int) $row['id']] = [
                'type' => (int) $row['type'],
                'active' => (int) $row['active'] === 1,
                'shopId' => $row['multishopID'] !== null ? (int) $row['multishopID'] : null,
                'customerGroupId' => $row['customergroupID'] !== null ? (int) $row['customergroupID'] : null,
                'countryIds' => [],
                'paymentIds' => [],
            ];
        }
        foreach (['countryIds' => ['s_premium_dispatch_countries', 'countryID'], 'paymentIds' => ['s_premium_dispatch_paymentmeans', 'paymentID']] as $field => [$table, $column]) {
            foreach ($this->connection->createQueryBuilder()->select('dispatchID', $column . ' AS record')->from($table)->executeQuery()->fetchAllAssociative() as $row) {
                if (isset($methods[(int) $row['dispatchID']])) {
                    $methods[(int) $row['dispatchID']][$field][] = (int) $row['record'];
                }
            }
        }

        return $methods;
    }

    /**
     * Records that need a shipping method: active delivery countries, payment methods, main shops and customer groups.
     *
     * @return Names
     */
    public function names(): array
    {
        $names = function (string $sql): array {
            $names = [];
            foreach ($this->connection->fetchAllNumeric($sql) as [$id, $name]) {
                $names[(int) $id] = (string) $name;
            }

            return $names;
        };

        return [
            'countries' => $names('SELECT id, countryname FROM s_core_countries WHERE active = 1 AND allow_shipping = 1 ORDER BY position, countryname, id'),
            'payments' => $names('SELECT id, description FROM s_core_paymentmeans WHERE active = 1 ORDER BY position, id'),
            'shops' => $names('SELECT id, name FROM s_core_shops WHERE main_id IS NULL AND active = 1 ORDER BY `default` DESC, position, id'),
            'groups' => $names('SELECT id, description FROM s_core_customergroups ORDER BY id'),
        ];
    }

    /**
     * Delivery countries without a standard method, per shop and customer group.
     *
     * @param array<int, Method> $methods
     * @param Names              $names
     *
     * @return array<string, Gap>
     */
    public static function countryGaps(array $methods, array $names): array
    {
        $covered = [];
        foreach (self::standard($methods) as $method) {
            if (array_intersect($method['paymentIds'], array_keys($names['payments'])) === []) {
                continue;
            }
            foreach ($method['countryIds'] as $country) {
                $covered[$country][$method['shopId'] ?? 0][$method['customerGroupId'] ?? 0] = true;
            }
        }
        $gaps = [];
        foreach (array_keys($names['countries']) as $country) {
            foreach (array_keys($names['shops']) as $shop) {
                foreach (array_keys($names['groups']) as $group) {
                    $found = $covered[$country] ?? [];
                    if (!isset($found[0][0]) && !isset($found[0][$group]) && !isset($found[$shop][0]) && !isset($found[$shop][$group])) {
                        $gaps[$country . '-' . $shop . '-' . $group] = ['country' => $country, 'shop' => $shop, 'group' => $group];
                    }
                }
            }
        }

        return $gaps;
    }

    /**
     * Active payment methods no active standard method is chosen for.
     *
     * @param array<int, Method> $methods
     * @param Names              $names
     *
     * @return list<int>
     */
    public static function paymentGaps(array $methods, array $names): array
    {
        $covered = array_merge(...array_values(array_map(static fn (array $method): array => $method['countryIds'] !== [] ? $method['paymentIds'] : [], self::standard($methods))));

        return array_values(array_diff(array_keys($names['payments']), $covered));
    }

    /**
     * Whether an active fallback method exists.
     *
     * @param array<int, Method> $methods
     */
    public static function hasFallback(array $methods): bool
    {
        return array_filter($methods, static fn (array $method): bool => $method['active'] && $method['type'] === ShippingMethodInput::TYPE_FALLBACK) !== [];
    }

    /**
     * What a change takes away: countries and payment methods that had a shipping method before and have none after it.
     *
     * @param array<int, Method> $before
     * @param array<int, Method> $after
     *
     * @return list<array{type: string, effect: 'check', count: int, examples: list<string>}>
     */
    public function lost(array $before, array $after): array
    {
        $names = $this->names();
        $lost = [];
        $fallback = self::hasFallback($after);
        $gaps = self::countryGaps($after, $names);
        // Without the last fallback all countries with a gap are affected, not only new ones
        $new = self::hasFallback($before) && !$fallback ? $gaps : array_diff_key($gaps, self::countryGaps($before, $names));
        $countries = array_intersect_key($names['countries'], array_column($new, 'country', 'country'));
        $gapsOf = array_count_values(array_column($gaps, 'country'));
        $all = \count($names['shops']) * \count($names['groups']);
        $everywhere = array_filter($countries, static fn (int $id): bool => ($gapsOf[$id] ?? 0) === $all, \ARRAY_FILTER_USE_KEY);
        foreach ($fallback ? ['countries_only_fallback' => $countries] : ['countries_without_shipping' => $everywhere, 'countries_partly_without_shipping' => array_diff_key($countries, $everywhere)] as $type => $affected) {
            if ($affected !== []) {
                $lost[] = self::entry($type, $affected);
            }
        }
        $payments = array_diff(self::paymentGaps($after, $names), self::paymentGaps($before, $names));
        if ($payments !== []) {
            $lost[] = self::entry('payments_without_shipping', array_intersect_key($names['payments'], array_flip($payments)));
        }

        return $lost;
    }

    /**
     * Overview for the user.
     *
     * @return array{countries: list<array{id: int, name: string, everywhere: bool, shops: list<string>, customerGroups: list<string>}>, payments: list<array{id: int, name: string}>, fallback: array{id: int, name: string}|null}
     */
    public function overview(): array
    {
        $methods = $this->methods();
        $names = $this->names();
        $byCountry = [];
        foreach (self::countryGaps($methods, $names) as $gap) {
            $byCountry[$gap['country']][] = $gap;
        }
        $all = \count($names['shops']) * \count($names['groups']);
        $countries = [];
        foreach ($byCountry as $country => $gaps) {
            $shops = array_unique(array_column($gaps, 'shop'));
            $groups = array_unique(array_column($gaps, 'group'));
            $countries[] = [
                'id' => $country,
                'name' => $names['countries'][$country],
                'everywhere' => \count($gaps) === $all,
                'shops' => \count($shops) < \count($names['shops']) ? array_values(array_intersect_key($names['shops'], array_flip($shops))) : [],
                'customerGroups' => \count($groups) < \count($names['groups']) ? array_values(array_intersect_key($names['groups'], array_flip($groups))) : [],
            ];
        }
        // The same order as in sAdmin::sGetPremiumDispatches()
        $fallback = $this->connection->fetchAssociative('SELECT id, name FROM s_premium_dispatch WHERE active = 1 AND type = 1 ORDER BY position, name, id LIMIT 1');

        return [
            'countries' => $countries,
            'payments' => array_map(static fn (int $id): array => ['id' => $id, 'name' => $names['payments'][$id]], self::paymentGaps($methods, $names)),
            'fallback' => $fallback !== false ? ['id' => (int) $fallback['id'], 'name' => (string) $fallback['name']] : null,
        ];
    }

    /**
     * @param array<int, Method> $methods
     *
     * @return array<int, Method>
     */
    private static function standard(array $methods): array
    {
        return array_filter($methods, static fn (array $method): bool => $method['active'] && $method['type'] === ShippingMethodInput::TYPE_STANDARD);
    }

    /**
     * @param array<int, string> $names
     *
     * @return array{type: string, effect: 'check', count: int, examples: list<string>}
     */
    private static function entry(string $type, array $names): array
    {
        return ['type' => $type, 'effect' => 'check', 'count' => \count($names), 'examples' => \array_slice(array_values($names), 0, 10)];
    }
}
