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
 * Invoice line (BG-25). Amounts are net; the line net amount (BT-131) is given in cents, exactly as the shop
 * calculated it for the document, so the e-invoice and the PDF show the same line amounts.
 */
final class InvoiceLine
{
    /**
     * UN/ECE Recommendation 20: "one" (piece, unit)
     */
    public const UNIT_PIECE = 'C62';

    public function __construct(
        public readonly string $name,
        public readonly float $quantity,
        // BT-146: net price of one unit, not negative (BR-27)
        public readonly float $netUnitPrice,
        // BT-131: net amount of the line in cents
        public readonly int $netAmountCents,
        public readonly string $taxCategory,
        // BT-152 in percent, e.g. 19.0
        public readonly float $taxRate,
        // BT-155: product number of the seller
        public readonly string $sellerProductId = '',
        // BT-130
        public readonly string $unitCode = self::UNIT_PIECE,
        // Tax of the line in cents as on the document, null if it is not known
        public readonly ?int $taxCents = null,
    ) {
    }
}
