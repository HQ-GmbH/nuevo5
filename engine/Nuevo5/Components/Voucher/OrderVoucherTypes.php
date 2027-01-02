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

namespace Nuevo5\Components\Voucher;

use Doctrine\DBAL\Connection;

/**
 * Type of the voucher of an order position (s_order_details.voucher_type): determined here once, from
 * s_emarketing_vouchers, when the order is created. Documents, DATEV export and backend only read the stored value, so
 * changing or deleting the entry later changes no order. NULL: no type known.
 */
final class OrderVoucherTypes
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The entry is found by its order number, as when its code is redeemed. If several have the same one (possible in
     * databases of Shopware 5), the ID decides: of the entry, or of the code if it has individual codes.
     */
    public function find(int $articleId, string $orderCode): ?VoucherType
    {
        if ($orderCode === '') {
            return null;
        }

        return VoucherType::ofStored($this->connection->fetchOne(
            'SELECT v.voucher_type FROM s_emarketing_vouchers v
             WHERE v.ordercode = :code
             ORDER BY CASE WHEN v.modus = 1 THEN EXISTS (SELECT 1 FROM s_emarketing_voucher_codes c WHERE c.id = :id AND c.voucherID = v.id)
                 ELSE v.id = :id END DESC, v.id
             LIMIT 1',
            ['code' => $orderCode, 'id' => $articleId]
        ));
    }

    /**
     * For a position the checkout has just written. Not part of its INSERT, because plugins may replace that
     * (Shopware_Modules_Order_SaveOrder_FilterDetailsSQL).
     */
    public function save(int $orderId, int $positionId, int $articleId, string $orderCode): void
    {
        $type = $this->find($articleId, $orderCode);
        if ($type !== null) {
            $this->connection->update('s_order_details', ['voucher_type' => $type->value], ['id' => $positionId, 'orderID' => $orderId]);
        }
    }
}
