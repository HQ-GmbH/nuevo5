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

namespace Nuevo5\Components\Order;

/**
 * Part of the shipping costs of an order with one tax rate, in whole cents: gross = net + tax.
 */
final class ShippingTaxLine
{
    public function __construct(
        public readonly float $taxRate,
        public readonly float $gross,
        public readonly float $net,
        public readonly float $tax,
    ) {
    }

    /**
     * @return array{taxRate: float, gross: float, net: float, tax: float}
     */
    public function toArray(): array
    {
        return ['taxRate' => $this->taxRate, 'gross' => $this->gross, 'net' => $this->net, 'tax' => $this->tax];
    }
}
