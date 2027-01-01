<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\OrderBundle\Service;

use Nuevo5\Components\Order\ShippingTaxStore;
use Nuevo5\Math\Cents;
use Shopware\Components\Cart\NetRounding\RoundingInterface;
use Shopware\Models\Order\Detail;
use Shopware\Models\Order\Order;

class CalculationService implements CalculationServiceInterface
{
    /**
     * @var RoundingInterface
     */
    private $rounding;

    public function __construct(RoundingInterface $rounding, private readonly ?ShippingTaxStore $shippingTaxes = null)
    {
        $this->rounding = $rounding;
    }

    public function recalculateOrderTotals(Order $order): void
    {
        $invoiceAmount = 0;
        $invoiceAmountNet = 0;
        $storesTaxRates = $order->getId() !== null && $this->shippingTaxes?->storesTaxRates((int) $order->getId(), (bool) $order->isProportionalCalculation()) === true;

        // Iterate order details to recalculate the amount.
        /** @var Detail $detail */
        foreach ($order->getDetails() as $detail) {
            $price = Cents::round((float) $detail->getPrice());

            $invoiceAmount += $price * $detail->getQuantity();

            $tax = $detail->getTax();

            $taxValue = $detail->getTaxRate();

            // Additional tax checks required for sw-2238, sw-2903 and sw-3164: the rate of an old position can be missing
            if ((!$storesTaxRates || $taxValue === null) && $tax && $tax->getId() !== 0 && $tax->getId() !== null && $tax->getTax() !== null) {
                $taxValue = (float) $tax->getTax();
            }

            if ($order->getNet()) {
                // nuevo5: as the cart, every position in whole cents; a single piece is not rounded by all rounding modes
                $invoiceAmountNet += Cents::round($this->rounding->round($price, $taxValue, $detail->getQuantity()));
            } else {
                $invoiceAmountNet += Cents::net($price * $detail->getQuantity(), (float) $taxValue);
            }
        }

        if ($order->getTaxFree()) {
            $order->setInvoiceAmountNet(Cents::round($invoiceAmount + $order->getInvoiceShippingNet()));
            $order->setInvoiceAmount($order->getInvoiceAmountNet());
        } elseif ($order->getNet()) {
            $order->setInvoiceAmountNet(Cents::round($invoiceAmount + $order->getInvoiceShippingNet()));
            $order->setInvoiceAmount(Cents::round($invoiceAmountNet + $order->getInvoiceShipping()));
        } else {
            $order->setInvoiceAmount(Cents::round($invoiceAmount + $order->getInvoiceShipping()));
            $order->setInvoiceAmountNet(Cents::round($invoiceAmountNet + $order->getInvoiceShippingNet()));
        }
    }
}
