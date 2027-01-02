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

/**
 * Type of an entry of s_emarketing_vouchers (voucher_type, docs/backend/vouchers.md): what becomes of it if it is worth
 * more than the products, alone or together with discounts. Entries without a type, e.g. those of Shopware 5 and of the
 * classic backend, leave the cart as a whole and stay valid.
 */
enum VoucherType: string
{
    /**
     * Discount promotion, redeemed with a discount code: reduced to the value of the products, the rest is forfeited
     */
    case Discount = 'discount';

    /**
     * Null without a type, also with one this version does not know
     */
    public static function ofStored(mixed $value): ?self
    {
        return \is_string($value) ? self::tryFrom($value) : null;
    }
}
