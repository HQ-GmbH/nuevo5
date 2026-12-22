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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use Doctrine\DBAL\Connection;

/**
 * A basic setting as each shop uses it: its own value, else that of its main shop, the first shop, the default.
 */
class ShopSettings
{
    private const FIRST_SHOP = 1;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<int, mixed> value by shop id
     */
    public function ofActiveShops(string $name): array
    {
        $element = $this->connection->fetchAssociative('SELECT id, value FROM s_core_config_elements WHERE name = ?', [$name]);
        if ($element === false) {
            return [];
        }
        $values = $this->connection->fetchAllKeyValue('SELECT shop_id, value FROM s_core_config_values WHERE element_id = ?', [$element['id']]);
        $settings = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, main_id FROM s_core_shops WHERE active = 1 ORDER BY id') as $shop) {
            $value = $values[(int) $shop['id']] ?? $values[(int) $shop['main_id']] ?? $values[self::FIRST_SHOP] ?? $element['value'];
            $settings[(int) $shop['id']] = \is_string($value) ? @unserialize($value, ['allowed_classes' => false]) : null;
        }

        return $settings;
    }

    /**
     * Value the shop is delivered with.
     */
    public function defaultOf(string $name): mixed
    {
        $value = $this->connection->fetchOne('SELECT value FROM s_core_config_elements WHERE name = ?', [$name]);

        return \is_string($value) ? @unserialize($value, ['allowed_classes' => false]) : null;
    }
}
