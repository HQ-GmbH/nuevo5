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

namespace Shopware\Components\Cart;

use Doctrine\DBAL\Connection;
use Enlight_Components_Session_Namespace as Session;
use Nuevo5\Math\Cents;
use Shopware\Components\Cart\Struct\DiscountContext;
use Shopware_Components_Config as Config;
use sSystem as System;

class ConditionalLineItemService implements ConditionalLineItemServiceInterface
{
    /**
     * @var System
     */
    private $system;

    /**
     * @var Session
     */
    private $session;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var BasketHelperInterface
     */
    private $basketHelper;

    /**
     * @var Connection
     */
    private $connection;

    public function __construct(
        System $sSystem, Session $session, Config $config, BasketHelperInterface $basketHelper, Connection $connection
    ) {
        $this->system = $sSystem;
        $this->session = $session;
        $this->config = $config;
        $this->basketHelper = $basketHelper;
        $this->connection = $connection;
    }

    public function addConditionalLineItem(string $name, string $orderNumber, float $price, float $tax, int $mode): void
    {
        $currencyFactor = empty($this->system->sCurrency['factor']) ? 1 : $this->system->sCurrency['factor'];
        $isNetPrice = empty($this->system->sUSERGROUPDATA['tax']) && !empty($this->system->sUSERGROUPDATA['id']);
        $sessionId = $this->session->get('sessionId');

        // nuevo5: percentages and currency factors give fractions of a cent
        $price = Cents::round($price);
        if ($isNetPrice) {
            $netPrice = $price;
        } else {
            $netPrice = Cents::net($price, $tax);
        }

        // nuevo5: also for customer groups with net prices, as vouchers and surcharges in sBasket
        if ($this->config->get('proportionalTaxCalculation') && !$this->session->get('taxFree')) {
            $this->basketHelper->addProportionalDiscount(
                new DiscountContext(
                    $sessionId,
                    BasketHelperInterface::DISCOUNT_ABSOLUTE,
                    $price,
                    $name,
                    $orderNumber,
                    $mode,
                    $currencyFactor,
                    $isNetPrice
                )
            );
        } else {
            $this->connection->insert(
                's_order_basket',
                [
                    'sessionID' => $sessionId,
                    'articlename' => $name,
                    'articleID' => 0,
                    'ordernumber' => $orderNumber,
                    'quantity' => 1,
                    'price' => $price,
                    'netprice' => $netPrice,
                    'tax_rate' => $tax,
                    'datum' => date('Y-m-d H:i:s'),
                    'modus' => $mode,
                    'currencyFactor' => $currencyFactor,
                ]
            );

            $this->connection->insert('s_order_basket_attributes', ['basketID' => $this->connection->lastInsertId()]);
        }
    }
}
