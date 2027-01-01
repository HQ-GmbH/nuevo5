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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\Math\Rounding;
use Shopware\Bundle\CartBundle\CartPositionsMode;
use Shopware\Components\Cart\Struct\Price;

/**
 * Table s_nuevo5_order_shipping_taxes: the shipping costs of every order per tax rate. Orders from before the table have
 * no lines and keep the former calculation; they are not converted.
 */
final class ShippingTaxStore
{
    private const TABLE = 's_nuevo5_order_shipping_taxes';

    private const ORDER = 'id, invoice_shipping, invoice_shipping_net, invoice_shipping_tax_rate, net, taxfree, is_proportional_calculation';

    public function __construct(
        private readonly Connection $connection,
        private readonly ShippingTaxCalculator $calculator,
    ) {
    }

    /**
     * Stored lines of an order, null without lines or if they no longer belong to its shipping costs.
     *
     * @param array<string, mixed>|null $order row of s_order if it is known already
     */
    public function load(int $orderId, ?array $order = null): ?ShippingTaxes
    {
        return $this->loadMany($order === null ? $this->orders([$orderId]) : [['id' => $orderId] + $order])[$orderId] ?? null;
    }

    /**
     * @param list<int> $orderIds
     *
     * @return array<int, ShippingTaxes> by ID of the order
     */
    public function loadByIds(array $orderIds): array
    {
        return $orderIds === [] ? [] : $this->loadMany($this->orders($orderIds));
    }

    public function save(int $orderId, ShippingTaxes $taxes): void
    {
        $this->delete([$orderId]);
        foreach ($taxes->lines as $line) {
            $this->connection->insert(self::TABLE, [
                'order_id' => $orderId,
                'tax_rate' => number_format($line->taxRate, 2, '.', ''),
                'gross' => number_format($line->gross, 2, '.', ''),
                'net' => number_format($line->net, 2, '.', ''),
                'tax' => number_format($line->tax, 2, '.', ''),
                'follows_products' => (int) $taxes->followsProducts,
            ]);
        }
    }

    /**
     * For a new order: the lines of the cart if they fit to the order that was saved. Otherwise false, then the caller
     * uses rebuild() as soon as the positions are saved; plugins may have changed the shipping costs.
     *
     * @param array<string, mixed> $order row of s_order
     */
    public function saveFromCart(int $orderId, array $order, ?ShippingTaxes $cart): bool
    {
        $order += ['invoice_shipping' => 0.0, 'invoice_shipping_net' => 0.0, 'invoice_shipping_tax_rate' => null, 'taxfree' => 0, 'is_proportional_calculation' => 0];
        if ($cart === null || !$cart->belongsTo($order) || abs($cart->net() - Rounding::round((float) $order['invoice_shipping_net'], 2)) >= 0.005) {
            return false;
        }
        $this->save($orderId, $cart);

        return true;
    }

    /**
     * Calculates the lines from the saved order and its positions.
     */
    public function rebuild(int $orderId, bool $followsProducts): void
    {
        $order = $this->orders([$orderId])[0] ?? null;
        if ($order === null) {
            return;
        }
        $gross = (float) $order['invoice_shipping'];
        $net = (float) $order['invoice_shipping_net'];
        $rate = $order['invoice_shipping_tax_rate'];
        $taxes = match (true) {
            (int) $order['taxfree'] === 1 => $this->calculator->taxFree($gross, $followsProducts),
            (int) $order['is_proportional_calculation'] === 1 => $this->calculator->divideGiven($gross, $net, $this->products($orderId, (int) $order['net'] === 1), 0.0),
            $rate === null => $this->calculator->fromAmounts($gross, $net, $this->products($orderId, (int) $order['net'] === 1), $this->taxRates()),
            default => $this->calculator->single($gross, (float) $rate, $net, $followsProducts),
        };
        if ($taxes === null) {
            return;
        }
        if ($taxes->isDivided() && (int) $order['is_proportional_calculation'] === 0) {
            $this->connection->update('s_order', ['is_proportional_calculation' => 1], ['id' => $orderId]);
        }
        $this->save($orderId, $taxes);
    }

    /**
     * Whether lines were stored for the order, even if they no longer belong to its shipping costs. Orders from before
     * the table have none.
     */
    public function hasLines(int $orderId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM ' . self::TABLE . ' WHERE order_id = ? LIMIT 1', [$orderId]) !== false;
    }

    /**
     * Whether 0 in s_order_details.tax_rate is the rate the customer bought with. The cart always stores the rate it
     * calculated with; only in orders from before this table, without proportional tax, 0 can also mean that it is missing.
     */
    public function storesTaxRates(int $orderId, bool $proportionalTax): bool
    {
        return $proportionalTax || $this->hasLines($orderId);
    }

    /**
     * @param list<int> $orderIds
     */
    public function delete(array $orderIds): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE order_id IN (?)',
            [$orderIds],
            [ArrayParameterType::INTEGER]
        );
    }

    /**
     * All tax rates of the shop, also those of the tax rules per country.
     *
     * @return list<float>
     */
    public function taxRates(): array
    {
        return array_map(floatval(...), $this->connection->fetchFirstColumn('SELECT tax FROM s_core_tax UNION SELECT tax FROM s_core_tax_rules ORDER BY tax'));
    }

    /**
     * Price of a product in an order, by which the shipping costs are divided.
     */
    public static function price(float $price, int $quantity, float $taxRate, bool $isNet): Price
    {
        $net = ($isNet ? $price : $price / (100 + $taxRate) * 100) * $quantity;

        return new Price($price * $quantity, $net, $taxRate, null);
    }

    /**
     * @return list<Price>
     */
    private function products(int $orderId, bool $isNet): array
    {
        return array_map(
            static fn (array $row): Price => self::price((float) $row['price'], (int) $row['quantity'], (float) $row['tax_rate'], $isNet),
            $this->connection->fetchAllAssociative(
                'SELECT price, quantity, tax_rate FROM s_order_details WHERE orderID = ? AND modus = ? ORDER BY id',
                [$orderId, CartPositionsMode::PRODUCT]
            )
        );
    }

    /**
     * @param list<int> $orderIds
     *
     * @return list<array<string, mixed>>
     */
    private function orders(array $orderIds): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT ' . self::ORDER . ' FROM s_order WHERE id IN (?)',
            [$orderIds],
            [ArrayParameterType::INTEGER]
        );
    }

    /**
     * @param list<array<string, mixed>> $orders
     *
     * @return array<int, ShippingTaxes>
     */
    private function loadMany(array $orders): array
    {
        $orders = array_column($orders, null, 'id');
        if ($orders === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT order_id, tax_rate, gross, net, tax, follows_products FROM ' . self::TABLE . ' WHERE order_id IN (?) ORDER BY order_id, tax_rate',
            [array_keys($orders)],
            [ArrayParameterType::INTEGER]
        );
        $lines = [];
        $follows = [];
        foreach ($rows as $row) {
            $id = (int) $row['order_id'];
            $lines[$id][] = new ShippingTaxLine((float) $row['tax_rate'], (float) $row['gross'], (float) $row['net'], (float) $row['tax']);
            $follows[$id] = (int) $row['follows_products'] === 1;
        }
        $result = [];
        foreach ($lines as $id => $ofOrder) {
            $taxes = new ShippingTaxes($ofOrder, $follows[$id]);
            if ($taxes->belongsTo($orders[$id])) {
                $result[$id] = $taxes;
            }
        }

        return $result;
    }
}
