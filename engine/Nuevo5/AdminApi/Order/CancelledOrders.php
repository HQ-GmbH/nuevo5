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

namespace Nuevo5\AdminApi\Order;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityNotFoundException;
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\NumberRangeIncrementerInterface;
use Shopware\Models\Article\Detail as ProductVariant;
use Shopware\Models\Country\Country;
use Shopware\Models\Customer\Address;
use Shopware\Models\Customer\Customer;
use Shopware\Models\Order\Billing;
use Shopware\Models\Order\Detail;
use Shopware\Models\Order\Order;
use Shopware\Models\Order\Shipping;
use Shopware\Models\Order\Status;

/**
 * Converts and deletes orders that were not completed in the checkout (status -1). Both lock the row of the order first,
 * so that two requests at the same time cannot convert an order twice or delete one that has just been converted.
 */
class CancelledOrders
{
    /**
     * Status of a converted order, as in the classic module ("in progress").
     */
    private const CONVERTED_STATUS = 1;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly NumberRangeIncrementerInterface $numbers,
        private readonly FilesystemOperator $privateFiles,
    ) {
    }

    /**
     * Locks the row of the order until the end of the transaction. False if it is not (or no longer) a cancelled order.
     */
    public static function lock(Connection $connection, int $id): bool
    {
        $status = $connection->fetchOne('SELECT status FROM s_order WHERE id = ? FOR UPDATE', [$id]);

        return $status !== false && (int) $status === -1;
    }

    /**
     * @return string number of the regular order
     */
    public function convert(int $id, bool $reduceStock): string
    {
        $number = $this->connection->transactional(function () use ($id, $reduceStock): string {
            // only orders that are still cancelled; the classic module renumbered any order
            $order = self::lock($this->connection, $id) ? $this->models->find(Order::class, $id) : null;
            if (!$order instanceof Order) {
                throw ProblemException::notFound('Unknown cancelled order.');
            }
            try {
                [$customer, $billing, $shipping] = self::addresses($order);
            } catch (EntityNotFoundException) {
                // the account was deleted, the order still has its id
                throw self::customerMissing('The customer account of the order does not exist any more.');
            }
            $stock = $reduceStock ? $this->stock($order) : [];

            // next number of the order number range ("invoice"), taken atomically; the classic module read and wrote it
            $number = (string) $this->numbers->increment('invoice');
            $order->setNumber($number);
            // The id of the visitor's session: the checkout deletes the order with this id when it is opened again
            $order->setTemporaryId('');
            foreach ($order->getDetails() as $detail) {
                \assert($detail instanceof Detail);
                $detail->setNumber($number);
            }
            foreach ($stock as [$variant, $newStock]) {
                $variant->setInStock($newStock);
            }
            // addresses only if the order has none; the classic module added them again
            if (!$order->getBilling() instanceof Billing) {
                $orderBilling = new Billing();
                self::copyAddress($billing, $orderBilling);
                $orderBilling->setNumber((string) $customer->getNumber());
                $orderBilling->setVatId((string) $billing->getVatId());
                $orderBilling->setCustomer($customer);
                $orderBilling->setOrder($order);
                $this->models->persist($orderBilling);
            }
            if (!$order->getShipping() instanceof Shipping) {
                $orderShipping = new Shipping();
                self::copyAddress($shipping, $orderShipping);
                $orderShipping->setCustomer($customer);
                $orderShipping->setOrder($order);
                $this->models->persist($orderShipping);
            }
            $status = $this->models->find(Status::class, self::CONVERTED_STATUS);
            if (!$status instanceof Status) {
                throw ProblemException::notFound('The order status "in progress" does not exist.');
            }
            $order->setOrderStatus($status);
            $this->models->flush();
            $this->cashVoucherCode($id, (int) $customer->getId());

            return $number;
        });
        $this->models->clear();

        return $number;
    }

    /**
     * Deletes the order with its positions. Orders with accounting documents stay (see OrderController::delete()); such
     * documents can only exist if a plugin or an earlier status change made them.
     *
     * @return 'deleted'|'missing'|'accounting_documents'
     */
    public function delete(int $id): string
    {
        $hashes = [];
        $result = $this->connection->transactional(function () use ($id, &$hashes): string {
            $order = self::lock($this->connection, $id) ? $this->models->find(Order::class, $id) : null;
            if (!$order instanceof Order) {
                return 'missing';
            }
            $documents = $this->connection->fetchAllAssociative(
                'SELECT doc.hash, t.`key` AS type FROM s_order_documents doc LEFT JOIN s_core_documents t ON t.id = doc.type WHERE doc.orderID = ?',
                [$id]
            );
            foreach ($documents as $document) {
                if ($document['type'] !== OrderDocuments::DELIVERY_NOTE) {
                    return 'accounting_documents';
                }
                $hashes[] = (string) $document['hash'];
            }
            $this->models->remove($order);
            $this->models->flush();

            return 'deleted';
        });
        foreach ($hashes as $hash) {
            $file = sprintf('documents/%s.pdf', basename($hash));
            if ($result === 'deleted' && $hash !== '' && $this->privateFiles->fileExists($file)) {
                $this->privateFiles->delete($file);
            }
        }

        return $result;
    }

    /**
     * @return array{Customer, Address, Address} customer, billing and shipping address of the account
     */
    private static function addresses(Order $order): array
    {
        $customer = $order->getCustomer();
        $billing = $customer instanceof Customer ? $customer->getDefaultBillingAddress() : null;
        if (!$customer instanceof Customer || !$billing instanceof Address) {
            throw self::customerMissing('The order has no customer account with a billing address.');
        }
        $shipping = $customer->getDefaultShippingAddress() ?? $billing;
        if (!$billing->getCountry() instanceof Country || !$shipping->getCountry() instanceof Country) {
            throw self::customerMissing('The address of the customer account has no country.');
        }

        return [$customer, $billing, $shipping];
    }

    /**
     * New stock of the ordered variants. All positions are checked; the classic module checked only the first one.
     *
     * @return list<array{ProductVariant, int}>
     */
    private function stock(Order $order): array
    {
        $quantities = [];
        foreach ($order->getDetails() as $detail) {
            \assert($detail instanceof Detail);
            if ($detail->getMode() === 0) {
                $number = (string) $detail->getArticleNumber();
                $quantities[$number] = ($quantities[$number] ?? 0) + (int) $detail->getQuantity();
            }
        }
        // always in the same order, so that two conversions cannot wait for each other
        ksort($quantities, \SORT_STRING);
        $stock = [];
        $missing = [];
        foreach ($quantities as $number => $quantity) {
            $variant = $this->models->getRepository(ProductVariant::class)->findOneBy(['number' => (string) $number]);
            if (!$variant instanceof ProductVariant) {
                continue;
            }
            $current = (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ? FOR UPDATE', [$variant->getId()]);
            if ($current - $quantity < 0 && $variant->getLastStock()) {
                $missing[] = (string) $variant->getNumber();
            }
            $stock[] = [$variant, $current - $quantity];
        }
        if ($missing !== []) {
            throw new ProblemException(409, 'Conflict', 'Some products have not enough stock.', extensions: ['code' => 'not_enough_stock', 'numbers' => $missing]);
        }

        return $stock;
    }

    /**
     * An individual voucher code in the order is used now, as after the checkout; otherwise it could be redeemed again or
     * be sent to another customer.
     */
    private function cashVoucherCode(int $orderId, int $customerId): void
    {
        $this->connection->executeStatement(
            'UPDATE s_emarketing_voucher_codes c
             INNER JOIN s_emarketing_vouchers v ON v.id = c.voucherID AND v.modus = 1
             INNER JOIN s_order_details d ON d.articleID = c.id AND d.modus = 2 AND d.articleordernumber = v.ordercode
             SET c.cashed = 1, c.userID = ?
             WHERE d.orderID = ? AND c.cashed = 0',
            [$customerId, $orderId]
        );
    }

    private static function copyAddress(Address $address, Billing|Shipping $target): void
    {
        // the address tables of orders do not take null in most text columns
        $target->setCompany((string) $address->getCompany());
        $target->setDepartment((string) $address->getDepartment());
        $target->setSalutation((string) $address->getSalutation());
        $target->setTitle((string) $address->getTitle());
        $target->setFirstName((string) $address->getFirstname());
        $target->setLastName((string) $address->getLastname());
        $target->setStreet((string) $address->getStreet());
        $target->setAdditionalAddressLine1((string) $address->getAdditionalAddressLine1());
        $target->setAdditionalAddressLine2((string) $address->getAdditionalAddressLine2());
        $target->setZipCode((string) $address->getZipcode());
        $target->setCity((string) $address->getCity());
        $target->setPhone((string) $address->getPhone());
        $country = $address->getCountry();
        if (!$country instanceof Country) {
            throw self::customerMissing('The address of the customer account has no country.');
        }
        $target->setCountry($country);
        $target->setState($address->getState());
    }

    private static function customerMissing(string $detail): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => 'customer_missing']);
    }
}
