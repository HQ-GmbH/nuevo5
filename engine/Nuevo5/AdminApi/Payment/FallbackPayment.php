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

namespace Nuevo5\AdminApi\Payment;

use Doctrine\DBAL\Connection;

/**
 * Payment method the shop uses when no other is left (basic setting "paymentdefault"), even if it is switched off or
 * restricted. A shop without a value of its own takes that of its main shop, then that of the first shop.
 */
final class FallbackPayment
{
    private const SETTING = 'paymentdefault';

    private const FIRST_SHOP = 1;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<int, list<string>> names of the shops by payment method
     */
    public function shops(): array
    {
        $element = $this->connection->fetchAssociative('SELECT id, value FROM s_core_config_elements WHERE name = ?', [self::SETTING]);
        if ($element === false) {
            return [];
        }
        $values = $this->connection->fetchAllKeyValue('SELECT shop_id, value FROM s_core_config_values WHERE element_id = ?', [$element['id']]);
        $shops = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, main_id, name FROM s_core_shops ORDER BY main_id IS NOT NULL, position, id') as $shop) {
            $value = $values[(int) $shop['id']] ?? $values[(int) $shop['main_id']] ?? $values[self::FIRST_SHOP] ?? $element['value'];
            $id = \is_string($value) ? @unserialize($value, ['allowed_classes' => false]) : null;
            if (is_numeric($id)) {
                $shops[(int) $id][] = (string) $shop['name'];
            }
        }

        return $shops;
    }
}
