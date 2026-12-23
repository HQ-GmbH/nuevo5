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
use Nuevo5\AdminApi\Theme\ThemeNames;

/**
 * Reads the shops with their currencies and page groups.
 */
final class ShopReader
{
    /**
     * Reference => query for the name of a record
     */
    private const NAMES = [
        'category' => 'SELECT description FROM s_categories WHERE id = ?',
        'locale' => "SELECT CONCAT(language, IF(territory <> '', CONCAT(' (', territory, ')'), '')) FROM s_core_locales WHERE id = ?",
        'currency' => 'SELECT name FROM s_core_currencies WHERE id = ?',
        'customerGroup' => 'SELECT description FROM s_core_customergroups WHERE id = ?',
    ];

    public function __construct(private readonly Connection $connection, private readonly ThemeNames $themeNames)
    {
    }

    /**
     * @param bool $lock until the end of the transaction, so that two users cannot give the same address to two shops
     *
     * @return array<int, ShopData> by ID, main shops in the order in which the shop looks for them
     */
    public function all(bool $lock = false): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM s_core_shops ORDER BY main_id IS NOT NULL, position, id' . ($lock ? ' FOR UPDATE' : ''));
        $currencies = $this->assignments('SELECT shop_id, currency_id AS assigned FROM s_core_shop_currencies ORDER BY currency_id');
        $pageGroups = $this->assignments('SELECT shop_id, group_id AS assigned FROM s_core_shop_pages ORDER BY group_id');
        $shops = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $shops[$id] = new ShopData(
                $id,
                (int) $row['default'] === 1,
                self::id($row['main_id']),
                (string) $row['name'],
                (string) $row['title'],
                (int) $row['position'],
                (int) $row['active'] === 1,
                (string) $row['host'],
                (string) $row['base_path'],
                (string) $row['base_url'],
                self::lines((string) $row['hosts']),
                (int) $row['secure'] === 1,
                self::id($row['template_id']),
                self::id($row['document_template_id']),
                self::id($row['category_id']),
                self::id($row['locale_id']),
                self::id($row['currency_id']),
                self::id($row['customer_group_id']),
                // A shop with itself as fallback has none, as in the demo data
                (int) $row['fallback_id'] !== $id ? self::id($row['fallback_id']) : null,
                (int) $row['customer_scope'] === 1,
                $currencies[$id] ?? [],
                $pageGroups[$id] ?? [],
            );
        }

        return $shops;
    }

    /**
     * @param key-of<self::NAMES>|'template' $type
     */
    public function name(string $type, ?int $id): ?string
    {
        if ($type === 'template') {
            return $id !== null ? $this->themeNames->byId($id) : null;
        }
        $name = $id !== null ? $this->connection->fetchOne(self::NAMES[$type], [$id]) : false;

        return $name !== false ? (string) $name : null;
    }

    /**
     * @return array<int, list<int>> by ID of the shop
     */
    private function assignments(string $sql): array
    {
        $assigned = [];
        foreach ($this->connection->fetchAllAssociative($sql) as $row) {
            $assigned[(int) $row['shop_id']][] = (int) $row['assigned'];
        }

        return $assigned;
    }

    private static function id(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @return list<string>
     */
    private static function lines(string $hosts): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), explode("\n", $hosts)), static fn (string $host): bool => $host !== '')));
    }
}
