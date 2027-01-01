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

namespace Nuevo5\Components\EInvoice;

/**
 * Document level allowance (BG-20), e.g. a voucher or a discount of the shop. Invoice lines must not have a
 * negative price (BR-27), so negative positions of an order become allowances with their own VAT category and rate.
 */
final class DocumentAllowance
{
    public function __construct(
        // BT-97, required without a reason code (BR-33)
        public readonly string $reason,
        // BT-92: positive net amount in cents
        public readonly int $amountCents,
        public readonly string $taxCategory,
        public readonly float $taxRate,
        // Positive tax in cents as on the document, null if it is not known
        public readonly ?int $taxCents = null,
    ) {
    }
}
