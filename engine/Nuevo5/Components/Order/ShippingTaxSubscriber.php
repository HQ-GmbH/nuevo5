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

use Closure;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;
use Nuevo5\Math\Rounding;
use Shopware\Bundle\CartBundle\CartPositionsMode;
use Shopware\Components\Cart\Struct\Price;
use Shopware\Models\Order\Detail;
use Shopware\Models\Order\Order;
use WeakMap;

/**
 * Keeps the stored tax of the shipping costs ({@see ShippingTaxes}) in step with every order that is saved through
 * Doctrine: both backends, the APIs and plugins. A new order gets its lines; if the shipping costs or positions of an
 * order with lines change, they are calculated once more, together with the net shipping costs, tax rate and totals of
 * the order. Orders without lines are from before and stay as they are.
 */
final class ShippingTaxSubscriber implements EventSubscriber
{
    private const ORDER_FIELDS = ['invoiceShipping', 'invoiceShippingNet', 'invoiceShippingTaxRate', 'isProportionalCalculation', 'taxFree', 'net'];

    private const DETAIL_FIELDS = ['price', 'quantity', 'taxRate', 'mode'];

    /**
     * @var WeakMap<Order, ShippingTaxes> calculated in the running flush, not yet written
     */
    private WeakMap $pending;

    /**
     * @var WeakMap<Order, int> IDs of the orders that the running flush deletes
     */
    private WeakMap $deleted;

    /**
     * @param Closure(): ShippingTaxStore      $store      the subscriber is created with the database connection and must not need it
     * @param Closure(): ShippingTaxCalculator $calculator
     */
    public function __construct(
        private readonly Closure $store,
        private readonly Closure $calculator,
    ) {
        $this->pending = new WeakMap();
        $this->deleted = new WeakMap();
    }

    public function getSubscribedEvents(): array
    {
        return [Events::onFlush, Events::postPersist, Events::postUpdate, Events::postRemove];
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $manager = $args->getObjectManager();
        $unit = $manager->getUnitOfWork();
        foreach ($unit->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof Order) {
                $this->deleted[$entity] = (int) $entity->getId();
            }
        }
        foreach ($this->affected($unit) as $order) {
            if ($unit->isScheduledForInsert($order)) {
                $taxes = $this->ofNewOrder($order, $unit);
                if ($taxes === null) {
                    continue;
                }
                $this->pending[$order] = $taxes;
                if ($taxes->isDivided() && !$order->isProportionalCalculation()) {
                    $order->setIsProportionalCalculation(true);
                    $unit->recomputeSingleEntityChangeSet($manager->getClassMetadata(Order::class), $order);
                }
            } elseif (!$unit->isScheduledForDelete($order)) {
                $this->recalculate($order, $manager);
            }
        }
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $this->write($args->getObject());
    }

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        $this->write($args->getObject());
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($entity instanceof Order && isset($this->deleted[$entity])) {
            ($this->store)()->delete([$this->deleted[$entity]]);
            unset($this->deleted[$entity], $this->pending[$entity]);

            return;
        }
        $this->write($entity);
    }

    /**
     * Within the transaction of the flush, so that order and lines are saved together or not at all.
     */
    private function write(object $entity): void
    {
        $order = $entity instanceof Detail ? $entity->getOrder() : $entity;
        if ($order instanceof Order && isset($this->pending[$order]) && (int) $order->getId() > 0) {
            ($this->store)()->save((int) $order->getId(), $this->pending[$order]);
            unset($this->pending[$order]);
        }
    }

    /**
     * New orders and those whose shipping costs or positions change in this flush.
     *
     * @return list<Order>
     */
    private function affected(UnitOfWork $unit): array
    {
        $orders = [];
        foreach ([...$unit->getScheduledEntityInsertions(), ...$unit->getScheduledEntityDeletions()] as $entity) {
            if ($entity instanceof Detail && $entity->getOrder() instanceof Order) {
                $orders[spl_object_id($entity->getOrder())] = $entity->getOrder();
            }
        }
        foreach ($unit->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Order) {
                $orders[spl_object_id($entity)] = $entity;
            }
        }
        foreach ($unit->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Order && self::changed($unit->getEntityChangeSet($entity), self::ORDER_FIELDS) !== []) {
                $orders[spl_object_id($entity)] = $entity;
            } elseif ($entity instanceof Detail && $entity->getOrder() instanceof Order && self::changed($unit->getEntityChangeSet($entity), self::DETAIL_FIELDS) !== []) {
                $orders[spl_object_id($entity->getOrder())] = $entity->getOrder();
            }
        }

        return array_values($orders);
    }

    /**
     * The amounts that came with the order stay as they are.
     */
    private function ofNewOrder(Order $order, UnitOfWork $unit): ?ShippingTaxes
    {
        $calculator = ($this->calculator)();
        $gross = (float) $order->getInvoiceShipping();
        $net = (float) $order->getInvoiceShippingNet();
        $rate = $order->getInvoiceShippingTaxRate();

        return match (true) {
            (bool) $order->getTaxFree() => $calculator->taxFree($gross),
            (bool) $order->isProportionalCalculation() => $calculator->divideGiven($gross, $net, self::products($order, $unit), (float) $rate),
            $rate === null => $calculator->fromAmounts($gross, $net, self::products($order, $unit), ($this->store)()->taxRates()),
            default => $calculator->single($gross, (float) $rate, $net),
        };
    }

    private function recalculate(Order $order, EntityManagerInterface $manager): void
    {
        $unit = $manager->getUnitOfWork();
        $changes = $unit->isScheduledForUpdate($order) ? self::changed($unit->getEntityChangeSet($order), self::ORDER_FIELDS) : [];
        $before = static fn (string $field, mixed $now): mixed => \array_key_exists($field, $changes) ? $changes[$field] : $now;
        $stored = ($this->store)()->load((int) $order->getId(), [
            'invoice_shipping' => $before('invoiceShipping', $order->getInvoiceShipping()),
            'invoice_shipping_tax_rate' => $before('invoiceShippingTaxRate', $order->getInvoiceShippingTaxRate()),
            'taxfree' => (int) $before('taxFree', $order->getTaxFree()),
            'is_proportional_calculation' => (int) $before('isProportionalCalculation', $order->isProportionalCalculation()),
        ]);
        if ($stored === null) {
            return;
        }

        $taxes = $this->ofChangedOrder($order, $stored, $changes, $unit);
        $this->apply($order, $taxes, $manager);
        if ($taxes->toArray() !== $stored->toArray()) {
            $this->pending[$order] = $taxes;
        }
    }

    /**
     * @param array<string, mixed> $changes field => former value
     */
    private function ofChangedOrder(Order $order, ShippingTaxes $stored, array $changes, UnitOfWork $unit): ShippingTaxes
    {
        $calculator = ($this->calculator)();
        $gross = (float) $order->getInvoiceShipping();
        $net = (float) $order->getInvoiceShippingNet();
        $onlyNet = \array_key_exists('invoiceShippingNet', $changes) && !\array_key_exists('invoiceShipping', $changes);
        $rate = $order->getInvoiceShippingTaxRate();
        $follows = $stored->followsProducts;
        if (\array_key_exists('isProportionalCalculation', $changes)) {
            $follows = (bool) $order->isProportionalCalculation();
        } elseif (!$order->isProportionalCalculation() && $rate !== null && \array_key_exists('invoiceShippingTaxRate', $changes)) {
            // somebody chose the rate: it no longer follows the products
            $follows = false;
        }

        if ($order->getTaxFree()) {
            return $calculator->taxFree($onlyNet ? $net : $gross, $follows);
        }
        $rate = (float) ($rate ?? max(array_map(static fn (ShippingTaxLine $line): float => $line->taxRate, $stored->lines)));
        if ($follows) {
            $products = self::products($order, $unit);
            $taxes = $calculator->divide($gross, $products, $rate);
            if ($taxes->isDivided()) {
                return $taxes;
            }
            $rate = $taxes->lines[0]->taxRate;
        }
        if ($onlyNet) {
            $gross = Rounding::round($net * (100 + $rate) / 100, 2);
        }

        // The net amount belongs to the costs and the rate it was stored with. Kept after another division, it could be a
        // cent off: a position that is added and removed again must not change the order.
        $givenNet = \array_key_exists('invoiceShippingNet', $changes)
            || (!$stored->isDivided() && abs($stored->lines[0]->taxRate - $rate) < 0.005 && abs($stored->gross() - $gross) < 0.005);

        return $calculator->single($gross, $rate, $givenNet ? $net : null, $follows);
    }

    /**
     * The fields of the order are the sum of the lines; the totals of the order follow by the difference. Without tax
     * both totals are the same and contain the net shipping costs, see CalculationService::recalculateOrderTotals().
     */
    private function apply(Order $order, ShippingTaxes $taxes, EntityManagerInterface $manager): void
    {
        $gross = Rounding::round($taxes->gross() - (float) $order->getInvoiceShipping(), 4);
        $net = Rounding::round($taxes->net() - (float) $order->getInvoiceShippingNet(), 4);
        $rate = $taxes->isDivided() ? 0.0 : $taxes->lines[0]->taxRate;
        $changed = false;
        if ($gross !== 0.0) {
            $order->setInvoiceShipping($taxes->gross());
            if (!$order->getTaxFree()) {
                $order->setInvoiceAmount(Rounding::round((float) $order->getInvoiceAmount() + $gross, 2));
            }
            $changed = true;
        }
        if ($net !== 0.0) {
            $order->setInvoiceShippingNet($taxes->net());
            $order->setInvoiceAmountNet(Rounding::round((float) $order->getInvoiceAmountNet() + $net, 2));
            if ($order->getTaxFree()) {
                $order->setInvoiceAmount((float) $order->getInvoiceAmountNet());
            }
            $changed = true;
        }
        if ((bool) $order->isProportionalCalculation() !== $taxes->isDivided()) {
            $order->setIsProportionalCalculation($taxes->isDivided());
            $changed = true;
        }
        // a tax-free order keeps its rate, in case it becomes taxed again
        if (!$order->getTaxFree() && $order->getInvoiceShippingTaxRate() !== null && abs((float) $order->getInvoiceShippingTaxRate() - $rate) >= 0.005) {
            $order->setInvoiceShippingTaxRate($rate);
            $changed = true;
        }
        if ($changed) {
            $manager->getUnitOfWork()->recomputeSingleEntityChangeSet($manager->getClassMetadata(Order::class), $order);
        }
    }

    /**
     * Prices of the products as they are after the flush.
     *
     * @return list<Price>
     */
    private static function products(Order $order, UnitOfWork $unit): array
    {
        $details = [];
        foreach ($order->getDetails() as $detail) {
            $details[spl_object_id($detail)] = $detail;
        }
        foreach ($unit->getScheduledEntityInsertions() as $entity) {
            // positions are also added without the collection of the order
            if ($entity instanceof Detail && $entity->getOrder() === $order) {
                $details[spl_object_id($entity)] = $entity;
            }
        }
        $prices = [];
        foreach ($details as $detail) {
            if ($unit->isScheduledForDelete($detail) || (int) $detail->getMode() !== CartPositionsMode::PRODUCT) {
                continue;
            }
            $prices[] = ShippingTaxStore::price((float) $detail->getPrice(), (int) $detail->getQuantity(), (float) $detail->getTaxRate(), (bool) $order->getNet());
        }

        return $prices;
    }

    /**
     * Former values of the fields that really change: forms send numbers also as text.
     *
     * @param array<string, mixed> $changeSet
     * @param list<string>         $fields
     *
     * @return array<string, mixed>
     */
    private static function changed(array $changeSet, array $fields): array
    {
        $changed = [];
        foreach ($fields as $field) {
            if (!isset($changeSet[$field]) || !\is_array($changeSet[$field])) {
                continue;
            }
            [$old, $new] = $changeSet[$field];
            if (($old === null) !== ($new === null) || (float) $old !== (float) $new) {
                $changed[$field] = $old;
            }
        }

        return $changed;
    }
}
