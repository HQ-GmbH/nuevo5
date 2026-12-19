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
 * Document totals (BG-22) in cents, calculated by InvoiceCalculator.
 */
final class InvoiceTotals
{
    /**
     * @param list<TaxBreakdown> $breakdown
     */
    public function __construct(
        // BT-106
        public readonly int $lineTotalCents,
        // BT-107
        public readonly int $allowanceTotalCents,
        // BT-109
        public readonly int $taxBasisCents,
        // BT-110
        public readonly int $taxTotalCents,
        // BT-112
        public readonly int $grandTotalCents,
        // BT-114
        public readonly int $roundingCents,
        // BT-115 = BT-112 - BT-113 + BT-114
        public readonly int $duePayableCents,
        public readonly array $breakdown,
        // BT-111: total VAT in the VAT accounting currency (BT-6), null without BT-6
        public readonly ?int $taxTotalInTaxCurrencyCents = null,
        // BT-113
        public readonly int $paidCents = 0,
    ) {
    }
}
