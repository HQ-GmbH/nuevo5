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

namespace Nuevo5\AdminApi\Controller;

use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\CustomerAddressInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Order\ShippingTaxStore;
use Nuevo5\Math\Cents;
use Shopware\Bundle\OrderBundle\Service\CalculationServiceInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Country\Country;
use Shopware\Models\Country\State;
use Shopware\Models\Dispatch\Dispatch;
use Shopware\Models\Order\Billing;
use Shopware\Models\Order\Order;
use Shopware\Models\Order\Shipping;
use Shopware\Models\Payment\Payment;
use Shopware\Models\Shop\Locale;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Order detail (step C3b2, docs/BACKEND-ARCHITEKTUR.md): the tab "Overview" of the order window of the Ext JS
 * backend with the details of the order, both addresses, the fields that can be edited there and the free text
 * fields of s_order_attributes, plus the status history.
 *
 * Changing sets only the fields sent: paid on, tracking code, shipping costs, the three comments and free text
 * fields; since C3b4 also shop, payment and dispatch method and both addresses with their free text fields (the tab
 * "Details"). Order and payment status are changed with PUT /orders/{id}/status (C3b3).
 * Like the Ext JS backend: protection against overwriting changes of others (field "changed"), recalculation of the
 * order totals when the shipping costs change (CalculationService of the core).
 *
 * Privileges of the resource "order": "read" to read, "update" to change.
 */
final class OrderDetailController
{
    public const ATTRIBUTE_TABLE = 's_order_attributes';

    public const BILLING_ATTRIBUTE_TABLE = 's_order_billingaddress_attributes';

    public const SHIPPING_ATTRIBUTE_TABLE = 's_order_shippingaddress_attributes';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * mediumtext holds more, but the Ext JS backend never sent that much
     */
    private const MAX_COMMENT = 65535;

    private const FIELDS = [
        'clearedDate', 'trackingCode', 'invoiceShipping', 'invoiceShippingNet', 'invoiceShippingTaxRate', 'comment',
        'customerComment', 'internalComment', 'attributes', 'shopId', 'paymentId', 'dispatchId', 'billingAddress',
        'shippingAddress',
    ];

    /**
     * Table of the address, of its free text fields and the setters of the order model, per address of an order.
     */
    private const ADDRESSES = [
        'billingAddress' => ['table' => 's_order_billingaddress', 'attributes' => self::BILLING_ATTRIBUTE_TABLE],
        'shippingAddress' => ['table' => 's_order_shippingaddress', 'attributes' => self::SHIPPING_ATTRIBUTE_TABLE],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly CalculationServiceInterface $calculation,
        private readonly AttributeForm $attributeForm,
        private readonly OrderLabels $labels,
        private readonly CustomerAddressInput $addressInput,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly ShippingTaxStore $shippingTaxes,
    ) {
    }

    /**
     * Choices and settings for the address forms of an order (C3b4): salutations, countries with states, the address
     * settings of the basic settings and the free text fields of both addresses. Shops, payment and dispatch methods
     * come from GET /orders/filter-options.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/form-options', methods: ['GET'], name: 'orders.form_options', acl: 'order:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $locale = $context->getIdentity()->locale ?? null;
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
        }

        return [
            'salutations' => $this->addressInput->salutations($this->snippets),
            'countries' => $this->addressInput->countries(),
            'settings' => $this->addressInput->settings(),
            'attributes' => [
                'billingAddress' => $this->attributeForm->describe(self::BILLING_ATTRIBUTE_TABLE, $locale),
                'shippingAddress' => $this->attributeForm->describe(self::SHIPPING_ATTRIBUTE_TABLE, $locale),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/{id}', methods: ['GET'], name: 'orders.detail', acl: 'order:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load($this->order($request), $context);
    }

    /**
     * Changes an order. Only the fields sent are changed. "changed" must be the value of the last read; if the order
     * was saved in the meantime, the answer is 409 (code "changed") unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/{id}', methods: ['PUT'], name: 'orders.update', acl: 'order:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $body = JsonBody::decode($request);
        if (!\array_key_exists('changed', $body) || ($body['changed'] !== null && !\is_string($body['changed']))) {
            throw ProblemException::badRequest('"changed" is required: the value of the last read, or null.');
        }
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $current = $this->connection->fetchAssociative('SELECT changed, is_proportional_calculation FROM s_order WHERE id = ?', [$id]);
        if ($current === false) {
            throw ProblemException::notFound('Unknown order.');
        }
        $stored = self::dateTime($current['changed']);
        if (!$force && $stored !== null && $stored !== $body['changed']) {
            throw new ProblemException(409, 'Conflict', 'The order was changed in the meantime.', 'about:blank', [], null, ['code' => 'changed', 'changed' => $stored]);
        }
        unset($body['changed'], $body['force']);

        $checked = $this->check($body, $id, (int) $current['is_proportional_calculation'] === 1, $this->shippingTaxes->load($id)?->isDivided() ?? false, $context);

        $order = $this->models->find(Order::class, $id);
        if (!$order instanceof Order) {
            throw ProblemException::notFound('Unknown order.');
        }
        $values = $checked['order'];
        if (\array_key_exists('clearedDate', $values)) {
            // fromArray, because the setter is not declared for null (clearing "paid on")
            $order->fromArray(['clearedDate' => $values['clearedDate'] !== null ? new DateTime($values['clearedDate'] . ' 00:00:00') : null]);
        }
        if (\array_key_exists('trackingCode', $values)) {
            $order->setTrackingCode($values['trackingCode']);
        }
        if (\array_key_exists('comment', $values)) {
            $order->setComment($values['comment']);
        }
        if (\array_key_exists('customerComment', $values)) {
            $order->setCustomerComment($values['customerComment']);
        }
        if (\array_key_exists('internalComment', $values)) {
            $order->setInternalComment($values['internalComment']);
        }
        $shippingBefore = [$order->getInvoiceShipping(), $order->getInvoiceShippingNet()];
        // the answer shows stored amounts rounded: the same amount sent again is no change
        if (\array_key_exists('invoiceShipping', $values) && !Cents::same($order->getInvoiceShipping(), $values['invoiceShipping'])) {
            $order->setInvoiceShipping($values['invoiceShipping']);
        }
        if (\array_key_exists('invoiceShippingNet', $values) && !Cents::same($order->getInvoiceShippingNet(), $values['invoiceShippingNet'])) {
            $order->setInvoiceShippingNet($values['invoiceShippingNet']);
        }
        if (\array_key_exists('invoiceShippingTaxRate', $values)) {
            $order->setInvoiceShippingTaxRate($values['invoiceShippingTaxRate']);
        }
        // As the Ext JS backend: new totals only when the shipping costs change (not when shop, payment or dispatch
        // method change)
        if ($shippingBefore !== [$order->getInvoiceShipping(), $order->getInvoiceShippingNet()]) {
            $this->calculation->recalculateOrderTotals($order);
        }
        if (isset($values['shopId'])) {
            $order->setShop($this->reference(Shop::class, $values['shopId']));
        }
        if (isset($values['paymentId'])) {
            $order->setPayment($this->reference(Payment::class, $values['paymentId']));
        }
        if (isset($values['dispatchId'])) {
            $order->setDispatch($this->reference(Dispatch::class, $values['dispatchId']));
        }
        $addressIds = [];
        foreach ($checked['addresses'] as $name => $address) {
            $entity = $name === 'billingAddress' ? $order->getBilling() : $order->getShipping();
            if (!$entity instanceof Billing && !$entity instanceof Shipping) {
                // orders without this address (e.g. from imports) are not completed here
                $this->models->clear();
                throw ProblemException::invalidFields([['field' => $name, 'code' => 'missing']]);
            }
            $this->applyAddress($entity, $address['address']);
            $addressIds[$name] = (int) $entity->getId();
        }

        $this->connection->beginTransaction();
        try {
            $this->models->flush();
            if ($checked['attributes'] !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $checked['attributes']);
            }
            foreach ($checked['addresses'] as $name => $address) {
                if ($address['attributes'] !== []) {
                    $this->attributeForm->persist(self::ADDRESSES[$name]['attributes'], $addressIds[$name], $address['attributes']);
                }
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        } finally {
            $this->models->clear();
        }

        return $this->load($id, $context);
    }

    /**
     * Changes of order and payment status, newest first, as the tab "History" of the Ext JS backend.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/orders/{id}/history', methods: ['GET'], name: 'orders.history', acl: 'order:read', requirements: self::ID)]
    public function history(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $states = $this->labels->forUser($context)->states();
        $state = static fn (array $names, mixed $value): ?array => $value === null ? null : OrderLabels::state($names, (int) $value);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT h.id, h.change_date, u.name AS user_name, h.previous_order_status_id, h.order_status_id,
                    h.previous_payment_status_id, h.payment_status_id, h.comment
             FROM s_order_history h
             LEFT JOIN s_core_auth u ON u.id = h.userID
             WHERE h.orderID = ?
             ORDER BY h.change_date DESC, h.id DESC',
            [$id]
        );

        return ['items' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'date' => self::dateTime($row['change_date']),
            'user' => self::text($row['user_name']),
            'previousOrderStatus' => $state($states['state'], $row['previous_order_status_id']),
            'orderStatus' => $state($states['state'], $row['order_status_id']),
            'previousPaymentStatus' => $state($states['payment'], $row['previous_payment_status_id']),
            'paymentStatus' => $state($states['payment'], $row['payment_status_id']),
            'comment' => self::text($row['comment']),
        ], $rows)];
    }

    /**
     * Shortened IP address, as the Ext JS backend shows it: IPv4 without the last part, IPv6 only the first 48 bits.
     */
    public static function maskAddress(?string $address): ?string
    {
        if ($address === null) {
            return null;
        }
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return substr($address, 0, (int) strrpos($address, '.')) . '.xxx';
        }
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $binary = (string) inet_pton($address);

            return (string) inet_ntop(substr($binary, 0, 6) . str_repeat("\0", 10));
        }

        // anything else (e.g. already anonymised by the shop) is shown as stored
        return $address;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{order: array<string, mixed>, attributes: array<string, mixed>, addresses: array<string, array{address: array<string, mixed>, attributes: array<string, mixed>}>}
     */
    private function check(array $body, int $orderId, bool $proportional, bool $divided, AdminApiContext $context): array
    {
        $errors = [];
        $order = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, self::FIELDS, true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }

        if (\array_key_exists('clearedDate', $body)) {
            $value = $body['clearedDate'];
            if ($value === null || $value === '') {
                $order['clearedDate'] = null;
            } elseif (!\is_string($value) || !self::isDate($value)) {
                $errors[] = ['field' => 'clearedDate', 'code' => 'type'];
            } else {
                $order['clearedDate'] = $value;
            }
        }
        foreach (['trackingCode' => 255, 'comment' => self::MAX_COMMENT, 'customerComment' => self::MAX_COMMENT, 'internalComment' => self::MAX_COMMENT] as $name => $maxLength) {
            if (!\array_key_exists($name, $body)) {
                continue;
            }
            $value = $body[$name] ?? '';
            if (!\is_string($value)) {
                $errors[] = ['field' => $name, 'code' => 'type'];
            } elseif (mb_strlen($value) > $maxLength) {
                $errors[] = ['field' => $name, 'code' => 'length'];
            } else {
                // comments keep their line breaks; only the tracking code is a single line
                $order[$name] = $name === 'trackingCode' ? trim($value) : $value;
            }
        }
        foreach (['invoiceShipping' => [0.0, 1000000.0], 'invoiceShippingNet' => [0.0, 1000000.0], 'invoiceShippingTaxRate' => [0.0, 100.0]] as $name => [$min, $max]) {
            if (!\array_key_exists($name, $body)) {
                continue;
            }
            $value = $body[$name];
            if (($name === 'invoiceShippingTaxRate' && $proportional) || ($name === 'invoiceShippingNet' && $divided)) {
                // With proportional tax calculation the rate follows from the positions, as in the Ext JS backend, and
                // with the stored division also the net amount
                $errors[] = ['field' => $name, 'code' => 'readOnly'];
            } elseif ((!\is_int($value) && !\is_float($value)) || !is_finite((float) $value)) {
                $errors[] = ['field' => $name, 'code' => 'type'];
            } elseif ($value < $min || $value > $max) {
                $errors[] = ['field' => $name, 'code' => 'range'];
            } else {
                $order[$name] = round((float) $value, 2);
            }
        }

        // All shops, payment and dispatch methods, also inactive ones, as in the Ext JS backend
        foreach (['shopId' => 's_core_shops', 'paymentId' => 's_core_paymentmeans', 'dispatchId' => 's_premium_dispatch'] as $name => $table) {
            if (!\array_key_exists($name, $body)) {
                continue;
            }
            $value = $body[$name];
            // $table is one of the constants above, never input
            if (!\is_int($value) || $this->connection->fetchOne('SELECT 1 FROM ' . $table . ' WHERE id = ?', [$value]) === false) {
                $errors[] = ['field' => $name, 'code' => 'option'];
            } else {
                $order[$name] = $value;
            }
        }

        $addresses = [];
        foreach (self::ADDRESSES as $name => $definition) {
            if (!\array_key_exists($name, $body)) {
                continue;
            }
            $input = $body[$name];
            if (\is_array($input) && $name === 'shippingAddress' && \array_key_exists('vatId', $input)) {
                // only the billing address of an order has a VAT id
                $errors[] = ['field' => $name . '.vatId', 'code' => 'unknown'];
                unset($input['vatId']);
            }
            $result = $this->addressInput->check($input, $name . '.', ['attributes']);
            array_push($errors, ...$result['errors']);
            $addressAttributes = [];
            if (\is_array($input) && \array_key_exists('attributes', $input)) {
                $fields = $this->attributeForm->describe($definition['attributes'], null)['fields'];
                $checked = $this->attributeForm->validate(
                    $fields,
                    $input['attributes'],
                    $name . '.attributes.',
                    $definition['attributes'],
                    // $definition is one of the constants above, never input
                    (int) $this->connection->fetchOne('SELECT id FROM ' . $definition['table'] . ' WHERE orderID = ?', [$orderId]),
                    $context
                );
                $addressAttributes = $checked['values'];
                array_push($errors, ...$checked['errors']);
            }
            $addresses[$name] = ['address' => $result['address'], 'attributes' => $addressAttributes];
        }

        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, null)['fields'];
            $result = $this->attributeForm->validate($fields, $body['attributes'], table: self::ATTRIBUTE_TABLE, foreignKey: $orderId, context: $context);
            $attributes = $result['values'];
            array_push($errors, ...$result['errors']);
        }

        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['order' => $order, 'attributes' => $attributes, 'addresses' => $addresses];
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT o.*, u.id AS customer_exists, u.customernumber, u.email, u.customergroup, g.description AS customergroup_name,
                    s.name AS shop_name, ls.name AS language_shop_name, p.description AS payment_name, d.name AS dispatch_name
             FROM s_order o
             LEFT JOIN s_user u ON u.id = o.userID
             LEFT JOIN s_core_customergroups g ON g.groupkey = u.customergroup
             LEFT JOIN s_core_shops s ON s.id = o.subshopID
             LEFT JOIN s_core_shops ls ON ls.id = o.language
             LEFT JOIN s_core_paymentmeans p ON p.id = o.paymentID
             LEFT JOIN s_premium_dispatch d ON d.id = o.dispatchID
             WHERE o.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown order.');
        }
        $labels = $this->labels->forUser($context);
        $states = $labels->states();
        $paymentId = (int) $row['paymentID'];
        $dispatchId = (int) $row['dispatchID'];
        $attributes = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];

        return [
            'id' => $id,
            'number' => (string) $row['ordernumber'],
            'orderTime' => self::dateTime($row['ordertime']),
            'changed' => self::dateTime($row['changed']),
            'invoiceAmount' => round((float) $row['invoice_amount'], 2),
            'invoiceAmountNet' => round((float) $row['invoice_amount_net'], 2),
            'invoiceShipping' => round((float) $row['invoice_shipping'], 2),
            'invoiceShippingNet' => round((float) $row['invoice_shipping_net'], 2),
            'invoiceShippingTaxRate' => $row['invoice_shipping_tax_rate'] !== null ? (float) $row['invoice_shipping_tax_rate'] : null,
            'proportionalTaxCalculation' => (int) $row['is_proportional_calculation'] === 1,
            'shippingTaxes' => $this->shippingTaxes->load($id, $row)?->lines() ?? [],
            'currency' => (string) $row['currency'],
            'currencyFactor' => (float) $row['currencyFactor'],
            'net' => (int) $row['net'] === 1,
            'taxFree' => (int) $row['taxfree'] === 1,
            'transactionId' => self::text($row['transactionID']),
            'clearedDate' => self::date($row['cleareddate']),
            'trackingCode' => (string) $row['trackingcode'],
            'comment' => (string) $row['comment'],
            'customerComment' => (string) $row['customercomment'],
            'internalComment' => (string) $row['internalcomment'],
            'referer' => self::text($row['referer']),
            'remoteAddress' => self::maskAddress(self::text($row['remote_addr'])),
            'deviceType' => self::text($row['deviceType']),
            'partnerId' => self::text($row['partnerID']),
            'shop' => $row['shop_name'] !== null ? ['id' => (int) $row['subshopID'], 'name' => (string) $row['shop_name']] : null,
            'languageShop' => $row['language_shop_name'] !== null ? ['id' => (int) $row['language'], 'name' => (string) $row['language_shop_name']] : null,
            'payment' => $row['payment_name'] !== null ? ['id' => $paymentId, 'name' => $labels->name('config_payment', $paymentId, (string) $row['payment_name'])] : null,
            'dispatch' => $row['dispatch_name'] !== null ? ['id' => $dispatchId, 'name' => $labels->name('config_dispatch', $dispatchId, (string) $row['dispatch_name'])] : null,
            'orderStatus' => OrderLabels::state($states['state'], (int) $row['status']),
            'paymentStatus' => OrderLabels::state($states['payment'], (int) $row['cleared']),
            'customer' => [
                'id' => (int) $row['userID'],
                'deleted' => $row['customer_exists'] === null,
                'number' => self::text($row['customernumber']),
                'email' => self::text($row['email']),
                'customerGroup' => $row['customergroup'] !== null ? ['key' => (string) $row['customergroup'], 'name' => (string) ($row['customergroup_name'] ?? $row['customergroup'])] : null,
            ],
            'billingAddress' => $this->address('billingAddress', $id, $context),
            'shippingAddress' => $this->address('shippingAddress', $id, $context),
            'attributes' => $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $attributes),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function address(string $name, int $orderId, AdminApiContext $context): ?array
    {
        $definition = self::ADDRESSES[$name];
        // the table is one of the constants above, never input
        $row = $this->connection->fetchAssociative(
            'SELECT a.*, c.countryname, st.name AS state_name FROM ' . $definition['table'] . ' a
             LEFT JOIN s_core_countries c ON c.id = a.countryID
             LEFT JOIN s_core_countries_states st ON st.id = a.stateID
             WHERE a.orderID = ?',
            [$orderId]
        );
        if ($row === false) {
            return null;
        }

        return [
            'company' => self::text($row['company']),
            'department' => self::text($row['department']),
            'salutation' => self::text($row['salutation']),
            'title' => self::text($row['title']),
            'firstname' => (string) $row['firstname'],
            'lastname' => (string) $row['lastname'],
            'street' => (string) $row['street'],
            'additionalAddressLine1' => self::text($row['additional_address_line1']),
            'additionalAddressLine2' => self::text($row['additional_address_line2']),
            'zipcode' => (string) $row['zipcode'],
            'city' => (string) $row['city'],
            'state' => self::text($row['state_name']),
            'stateId' => $row['stateID'] !== null && (int) $row['stateID'] > 0 ? (int) $row['stateID'] : null,
            'country' => self::text($row['countryname']),
            'countryId' => (int) $row['countryID'] > 0 ? (int) $row['countryID'] : null,
            'phone' => self::text($row['phone']),
            // only the billing address has a VAT id
            'vatId' => self::text($row['ustid'] ?? null),
            'attributes' => $this->attributeForm->values(
                $definition['attributes'],
                (int) $row['id'],
                $this->attributeForm->describe($definition['attributes'], $context->getIdentity()->locale ?? null)['fields']
            ),
        ];
    }

    /**
     * Sets a checked address (values of {@see CustomerAddressInput::check}) on the address of the order. Fields that
     * were not sent are emptied: the address is always sent whole, as the forms of the Ext JS backend did.
     *
     * @param array<string, mixed> $address
     */
    private function applyAddress(Billing|Shipping $entity, array $address): void
    {
        $text = static fn (string $name): string => (string) ($address[$name] ?? '');
        $entity->setSalutation($text('salutation'));
        $entity->setTitle($text('title'));
        $entity->setCompany($text('company'));
        $entity->setDepartment($text('department'));
        $entity->setFirstName($text('firstname'));
        $entity->setLastName($text('lastname'));
        $entity->setStreet($text('street'));
        $entity->setAdditionalAddressLine1($text('additionalAddressLine1'));
        $entity->setAdditionalAddressLine2($text('additionalAddressLine2'));
        $entity->setZipCode($text('zipcode'));
        $entity->setCity($text('city'));
        $entity->setPhone($text('phone'));
        if ($entity instanceof Billing) {
            $entity->setVatId($text('vatId'));
        }
        $entity->setCountry($this->reference(Country::class, (int) $address['country']));
        $entity->setState(\is_int($address['state'] ?? null) ? $this->reference(State::class, $address['state']) : null);
    }

    /**
     * Reference to a record whose id was checked before.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function reference(string $class, int $id): object
    {
        $entity = $this->models->getReference($class, $id);
        if ($entity === null) {
            throw ProblemException::notFound('Unknown record.');
        }

        return $entity;
    }

    /**
     * Id of an order of the list (with number, not cancelled), else 404, as in {@see OrderController}.
     */
    private function order(Request $request): int
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ? AND ordernumber IS NOT NULL AND status <> -1', [$id]) === false) {
            throw ProblemException::notFound('Unknown order.');
        }

        return $id;
    }

    private static function isDate(string $value): bool
    {
        $date = DateTime::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private static function date(mixed $value): ?string
    {
        $value = self::dateTime($value);

        return $value !== null ? substr($value, 0, 10) : null;
    }

    private static function dateTime(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 19) : null;
    }

    private static function text(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
