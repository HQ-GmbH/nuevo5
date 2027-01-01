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

use Nuevo5\Math\Rounding;
use Shopware\Components\Cart\Struct\Price;

/**
 * The shipping costs of an order per tax rate. Calculated once, in the cart or when the order is changed, and stored
 * with the order ({@see ShippingTaxStore}); documents, e-invoice, DATEV export and the APIs only read it.
 */
final class ShippingTaxes
{
    /**
     * @param non-empty-list<ShippingTaxLine> $lines           sorted by tax rate
     * @param bool                            $followsProducts the tax follows the products of the order: with products
     *                                                         of several tax rates it is divided. False with a fixed
     *                                                         tax rate
     */
    public function __construct(
        public readonly array $lines,
        public readonly bool $followsProducts,
    ) {
    }

    public function gross(): float
    {
        return Rounding::round(array_sum(array_map(static fn (ShippingTaxLine $line): float => $line->gross, $this->lines)), 2);
    }

    public function net(): float
    {
        return Rounding::round(array_sum(array_map(static fn (ShippingTaxLine $line): float => $line->net, $this->lines)), 2);
    }

    public function isDivided(): bool
    {
        return \count($this->lines) > 1;
    }

    /**
     * Whether the lines belong to these shipping costs. Plugins and scripts that write to s_order directly do not know
     * the lines; then they no longer count.
     *
     * @param array<string, mixed> $order invoice_shipping, invoice_shipping_tax_rate, taxfree, is_proportional_calculation
     */
    public function belongsTo(array $order): bool
    {
        if (abs($this->gross() - Rounding::round((float) $order['invoice_shipping'], 2)) >= 0.005) {
            return false;
        }
        if ((int) $order['taxfree'] === 1) {
            return !$this->isDivided() && $this->lines[0]->taxRate === 0.0;
        }
        // with the division and products of one tax rate there is one line
        if ((int) $order['is_proportional_calculation'] === 1) {
            return true;
        }

        return !$this->isDivided()
            && ($order['invoice_shipping_tax_rate'] === null
            || abs($this->lines[0]->taxRate - (float) $order['invoice_shipping_tax_rate']) < 0.005);
    }

    /**
     * For the cart, which keeps the shares as prices.
     *
     * @return list<Price>
     */
    public function prices(): array
    {
        return array_map(static fn (ShippingTaxLine $line): Price => new Price($line->gross, $line->net, $line->taxRate, $line->tax), $this->lines);
    }

    /**
     * Plain arrays: the cart is also stored as JSON for payment providers.
     *
     * @return array{followsProducts: bool, lines: list<array{taxRate: float, gross: float, net: float, tax: float}>}
     */
    public function toArray(): array
    {
        return ['followsProducts' => $this->followsProducts, 'lines' => $this->lines()];
    }

    /**
     * @return list<array{taxRate: float, gross: float, net: float, tax: float}>
     */
    public function lines(): array
    {
        return array_map(static fn (ShippingTaxLine $line): array => $line->toArray(), $this->lines);
    }

    /**
     * Counterpart of toArray(); null if the value is something else, for example from a cart of an older version.
     */
    public static function fromArray(mixed $value): ?self
    {
        if (!\is_array($value) || !\is_array($value['lines'] ?? null)) {
            return null;
        }
        $lines = [];
        foreach ($value['lines'] as $line) {
            if (!\is_array($line) || !isset($line['taxRate'], $line['gross'], $line['net'], $line['tax'])) {
                return null;
            }
            $lines[] = new ShippingTaxLine((float) $line['taxRate'], (float) $line['gross'], (float) $line['net'], (float) $line['tax']);
        }

        return $lines === [] ? null : new self($lines, (bool) ($value['followsProducts'] ?? false));
    }
}
