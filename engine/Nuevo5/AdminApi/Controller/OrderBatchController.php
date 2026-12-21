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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Order\OrderDocuments;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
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
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Batch processing of orders and cancelled orders (step C3b7, docs/BACKEND-ARCHITEKTUR.md), as the batch window of the
 * order module (Shopware_Controllers_Backend_Order: batchProcess, mergeDocuments) and the conversion of the module for
 * cancelled orders (Shopware_Controllers_Backend_CanceledOrder: getOrder, convertOrder) of the Ext JS backend.
 *
 * The batch works on a few orders per request, so the client shows the progress and can stop between requests.
 * Each order is processed on its own: an error of one order does not stop the others. Mails are drafted here and
 * sent with POST /orders/{id}/mail, so the same checks and events apply as for a single order.
 *
 * Unlike the Ext JS backend: accounting documents (everything but delivery notes) are never created again over an
 * existing one (GoBD, see OrderDocuments); a cancellation takes the number of the newest invoice of the order. A
 * cancelled order is converted only if it is still cancelled, takes the next number of the order number range
 * atomically and keeps addresses it already has.
 *
 * Privileges: "order" "update" for the batch, "read" for the merged PDF, "canceledorder" "read" for the list of
 * cancelled orders and, together with "order" "update", for converting one.
 */
final class OrderBatchController
{
    /**
     * Orders per request; the client sends fewer to show the progress.
     */
    public const MAX_ORDERS = 50;

    /**
     * Orders of one merged PDF.
     */
    public const MAX_MERGE = 200;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const FIELDS = ['orderIds', 'orderStatusId', 'paymentStatusId', 'document', 'mail', 'attachDocument'];

    /**
     * Status of a converted order, as in the Ext JS backend ("in progress").
     */
    private const CONVERTED_STATUS = 1;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly NumberRangeIncrementerInterface $numbers,
        private readonly OrderDocuments $documents,
        private readonly OrderLabels $labels,
        private readonly OrderStatusController $mails,
    ) {
    }

    /**
     * Processes orders: order and/or payment status, a document of one type and the draft of a mail, in this order
     * per order. "document": {"typeId": int, "overwrite": bool}; an existing document of the type is kept and named
     * in "documentSkipped" (accounting documents always, delivery notes unless "overwrite"). "mail": draft of the
     * status mail if a status changed, else of the template of the document type, else of the default template;
     * "attachDocument": the newest document of the type as attachment of the draft. Without template for the new
     * status there is no draft, as for a single order.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/orders/batch', methods: ['POST'], name: 'orders.batch', acl: 'order:update')]
    public function batch(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, self::FIELDS, true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $orderIds = $body['orderIds'] ?? null;
        if (!\is_array($orderIds) || !array_is_list($orderIds) || $orderIds === []) {
            $errors[] = ['field' => 'orderIds', 'code' => 'required'];
            $orderIds = [];
        } elseif (\count($orderIds) > self::MAX_ORDERS || array_filter($orderIds, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            $errors[] = ['field' => 'orderIds', 'code' => 'type'];
            $orderIds = [];
        }
        $statuses = [];
        foreach (['orderStatusId' => Status::GROUP_STATE, 'paymentStatusId' => Status::GROUP_PAYMENT] as $name => $group) {
            $value = $body[$name] ?? null;
            if ($value === null) {
                continue;
            }
            // -1 ("cancelled") belongs to the module for cancelled orders, as in PUT /orders/{id}/status
            $status = \is_int($value) && !($group === Status::GROUP_STATE && $value === -1) ? $this->models->find(Status::class, $value) : null;
            if (!$status instanceof Status || $status->getGroup() !== $group) {
                $errors[] = ['field' => $name, 'code' => 'option'];
                continue;
            }
            $statuses[$name] = $status->getId();
        }
        $type = null;
        $overwrite = false;
        $document = $body['document'] ?? null;
        if ($document !== null) {
            if (!\is_array($document) || array_is_list($document)) {
                $errors[] = ['field' => 'document', 'code' => 'type'];
            } else {
                foreach (array_keys($document) as $name) {
                    if (!\in_array($name, ['typeId', 'overwrite'], true)) {
                        $errors[] = ['field' => 'document.' . $name, 'code' => 'unknown'];
                    }
                }
                $typeId = $document['typeId'] ?? null;
                $type = \is_int($typeId) ? $this->documents->type($typeId) : null;
                if ($type === null) {
                    $errors[] = ['field' => 'document.typeId', 'code' => \array_key_exists('typeId', $document) ? 'option' : 'required'];
                }
                $overwrite = $document['overwrite'] ?? false;
                if (!\is_bool($overwrite)) {
                    $errors[] = ['field' => 'document.overwrite', 'code' => 'type'];
                    $overwrite = false;
                }
            }
        }
        $flags = [];
        foreach (['mail', 'attachDocument'] as $name) {
            $flags[$name] = $body[$name] ?? false;
            if (!\is_bool($flags[$name])) {
                $errors[] = ['field' => $name, 'code' => 'type'];
            }
        }
        if ($flags['attachDocument'] === true && $type === null) {
            $errors[] = ['field' => 'attachDocument', 'code' => 'document'];
        }
        if ($errors === [] && $statuses === [] && $type === null && $flags['mail'] !== true) {
            throw ProblemException::badRequest('Nothing to do: send a status, a document or "mail": true.');
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $items = [];
        foreach (array_values(array_unique($orderIds)) as $orderId) {
            \assert(\is_int($orderId));
            $items[] = $this->process($orderId, $statuses, $type, $overwrite === true, $flags['mail'] === true, $flags['attachDocument'] === true, $context);
        }

        return ['items' => $items];
    }

    /**
     * One PDF of the documents of one type of the given orders ("orderIds": comma-separated, at most 200;
     * "typeId"), in the order of the ids, as the merged document of the batch window of the Ext JS backend. 404 if
     * none of the orders has such a document.
     */
    #[AdminRoute(path: '/orders/documents/merged', methods: ['GET'], name: 'orders.documents.merged', acl: 'order:read', query: ['download', 'orderIds', 'typeId'])]
    public function merged(Request $request, AdminApiContext $context): Response
    {
        $ids = $request->query->get('orderIds');
        $typeId = $request->query->get('typeId');
        $errors = [];
        $orderIds = [];
        if (!\is_string($ids) || preg_match('/^[1-9][0-9]{0,9}(,[1-9][0-9]{0,9})*$/', $ids) !== 1) {
            $errors[] = ['field' => 'orderIds', 'code' => 'required'];
        } else {
            $orderIds = array_values(array_unique(array_map('intval', explode(',', $ids))));
            if (\count($orderIds) > self::MAX_MERGE) {
                $errors[] = ['field' => 'orderIds', 'code' => 'length'];
            }
        }
        $type = \is_string($typeId) && ctype_digit($typeId) ? $this->documents->type((int) $typeId) : null;
        if ($type === null) {
            $errors[] = ['field' => 'typeId', 'code' => $typeId === null ? 'required' : 'option'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        \assert($type !== null);

        // only orders of the list, in the order of the request
        $known = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM s_order WHERE id IN (?) AND ordernumber IS NOT NULL AND status <> -1',
            [$orderIds],
            [ArrayParameterType::INTEGER]
        ));
        $orderIds = array_values(array_filter($orderIds, static fn (int $id): bool => \in_array($id, $known, true)));
        $pdf = $orderIds === [] ? null : $this->documents->merge($orderIds, $type['id']);
        if ($pdf === null) {
            throw ProblemException::notFound('None of the orders has a document of this type.');
        }

        return OrderDocumentController::pdf($pdf, $type['key'] . '.pdf', $request->query->getBoolean('download'));
    }

    public static function cancelledDefinition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'o.id', ListColumn::TYPE_INTEGER),
            new ListColumn('orderTime', 'o.ordertime', ListColumn::TYPE_DATETIME),
            new ListColumn('invoiceAmount', 'o.invoice_amount', filterable: false),
            new ListColumn('paymentId', 'o.paymentID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('payment', 'p.description', filterable: false, searchable: true),
            new ListColumn('shopId', 'o.subshopID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('customerId', 'o.userID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('email', 'u.email', searchable: true),
            new ListColumn('lastname', 'ua.lastname', searchable: true),
            new ListColumn('firstname', 'ua.firstname', searchable: true),
            new ListColumn('company', 'ua.company', searchable: true),
        ], '-orderTime', 'o.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/orders/cancelled/schema', methods: ['GET'], name: 'orders.cancelled.schema', acl: 'canceledorder:read')]
    public function cancelledSchema(Request $request, AdminApiContext $context): array
    {
        return self::cancelledDefinition()->describe();
    }

    /**
     * Orders that were not completed (status -1, from the checkout), as the tab "Orders" of the module for cancelled
     * orders of the Ext JS backend. The customer is shown with the default billing address of the account, because
     * such orders have no addresses of their own.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/orders/cancelled', methods: ['GET'], name: 'orders.cancelled', acl: 'canceledorder:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('abgebrochene-bestellungen', personalData: true)]
    public function cancelled(Request $request, AdminApiContext $context): array
    {
        $definition = self::cancelledDefinition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'o.id',
                'o.ordertime',
                'o.invoice_amount',
                'o.currency',
                'o.paymentID',
                'p.description AS payment_name',
                'o.subshopID',
                's.name AS shop_name',
                'o.userID',
                'u.id AS customer_exists',
                'u.email',
                'ua.company',
                'ua.firstname',
                'ua.lastname',
                '(SELECT COUNT(*) FROM s_order_details od WHERE od.orderID = o.id) AS positions'
            )
            ->from('s_order', 'o')
            ->leftJoin('o', 's_user', 'u', 'u.id = o.userID')
            ->leftJoin('u', 's_user_addresses', 'ua', 'ua.id = u.default_billing_address_id')
            ->leftJoin('o', 's_core_paymentmeans', 'p', 'p.id = o.paymentID')
            ->leftJoin('o', 's_core_shops', 's', 's.id = o.subshopID')
            ->where('o.status = -1');
        $total = $definition->apply($builder, $query);

        $labels = $this->labels->forUser($context);
        $data = [];
        $rows = $builder->executeQuery()->fetchAllAssociative();
        foreach ($rows as $row) {
            $paymentId = (int) $row['paymentID'];
            $data[] = [
                'id' => (int) $row['id'],
                'orderTime' => \is_string($row['ordertime']) ? substr($row['ordertime'], 0, 19) : null,
                'invoiceAmount' => round((float) $row['invoice_amount'], 2),
                'currency' => (string) $row['currency'],
                'payment' => $row['payment_name'] !== null ? ['id' => $paymentId, 'name' => $labels->name('config_payment', $paymentId, (string) $row['payment_name'])] : null,
                'shop' => $row['shop_name'] !== null ? ['id' => (int) $row['subshopID'], 'name' => (string) $row['shop_name']] : null,
                'customer' => $row['customer_exists'] === null ? null : [
                    'id' => (int) $row['userID'],
                    'email' => (string) $row['email'],
                    'company' => $row['company'] === null || $row['company'] === '' ? null : (string) $row['company'],
                    'firstname' => (string) $row['firstname'],
                    'lastname' => (string) $row['lastname'],
                ],
                'positions' => (int) $row['positions'],
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Converts a cancelled order into a regular order with the next order number and status "in progress", as
     * convertOrder of the Ext JS backend: the addresses come from the customer account if the order has none.
     * "refreshInStock": true takes the quantities from the stock; 409 with code "not_enough_stock" and the product
     * numbers if a product on sale would drop below zero. 409 with code "customer_missing" without customer account or
     * billing address.
     *
     * @return array{id: int, number: string}
     */
    #[AdminRoute(path: '/orders/cancelled/{id}/convert', methods: ['POST'], name: 'orders.cancelled.convert', acl: 'order:update', requirements: self::ID)]
    public function convert(Request $request, AdminApiContext $context): array
    {
        if (!$context->isAllowed('canceledorder', 'read')) {
            throw ProblemException::forbidden('Converting a cancelled order needs the privilege to read cancelled orders.');
        }
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if ($name !== 'refreshInStock') {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $refresh = $body['refreshInStock'] ?? false;
        if (!\is_bool($refresh)) {
            $errors[] = ['field' => 'refreshInStock', 'code' => 'type'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $order = $this->models->find(Order::class, (int) $request->attributes->get('id'));
        // only orders that are still cancelled; the Ext JS backend renumbered any order
        if (!$order instanceof Order || $order->getOrderStatus()->getId() !== -1) {
            throw ProblemException::notFound('Unknown cancelled order.');
        }
        $customer = $order->getCustomer();
        $billing = $customer instanceof Customer ? $customer->getDefaultBillingAddress() : null;
        if (!$customer instanceof Customer || !$billing instanceof Address) {
            throw new ProblemException(409, 'Conflict', 'The order has no customer account with a billing address.', extensions: ['code' => 'customer_missing']);
        }
        $shipping = $customer->getDefaultShippingAddress() ?? $billing;
        if (!$billing->getCountry() instanceof Country || !$shipping->getCountry() instanceof Country) {
            throw new ProblemException(409, 'Conflict', 'The address of the customer account has no country.', extensions: ['code' => 'customer_missing']);
        }

        $stock = [];
        if ($refresh === true) {
            $missing = [];
            foreach ($order->getDetails() as $detail) {
                \assert($detail instanceof Detail);
                $variant = $detail->getMode() === 0 ? $this->models->getRepository(ProductVariant::class)->findOneBy(['number' => $detail->getArticleNumber()]) : null;
                if (!$variant instanceof ProductVariant) {
                    continue;
                }
                $newStock = (int) $variant->getInStock() - (int) $detail->getQuantity();
                if ($newStock < 0 && $variant->getLastStock()) {
                    $missing[] = (string) $variant->getNumber();
                }
                $stock[] = [$variant, $newStock];
            }
            if ($missing !== []) {
                throw new ProblemException(409, 'Conflict', 'Some products have not enough stock.', extensions: ['code' => 'not_enough_stock', 'numbers' => $missing]);
            }
        }

        // next number of the order number range ("invoice"), taken atomically; the Ext JS backend read and wrote it
        $number = (string) $this->numbers->increment('invoice');
        $order->setNumber($number);
        foreach ($order->getDetails() as $detail) {
            \assert($detail instanceof Detail);
            $detail->setNumber($number);
        }
        foreach ($stock as [$variant, $newStock]) {
            $variant->setInStock($newStock);
        }
        // addresses only if the order has none; the Ext JS backend added them again
        if (!$order->getBilling() instanceof Billing) {
            $orderBilling = new Billing();
            $this->copyAddress($billing, $orderBilling);
            $orderBilling->setNumber((string) $customer->getNumber());
            $orderBilling->setVatId((string) $billing->getVatId());
            $orderBilling->setCustomer($customer);
            $orderBilling->setOrder($order);
            $this->models->persist($orderBilling);
        }
        if (!$order->getShipping() instanceof Shipping) {
            $orderShipping = new Shipping();
            $this->copyAddress($shipping, $orderShipping);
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
        $id = (int) $order->getId();
        $this->models->clear();

        return ['id' => $id, 'number' => $number];
    }

    /**
     * @param array<string, int>                             $statuses
     * @param array{id: int, key: string, name: string}|null $type
     *
     * @return array<string, mixed>
     */
    private function process(int $orderId, array $statuses, ?array $type, bool $overwrite, bool $mail, bool $attach, AdminApiContext $context): array
    {
        $item = [
            'id' => $orderId,
            'number' => null,
            'ok' => false,
            'orderStatus' => null,
            'paymentStatus' => null,
            'document' => null,
            'documentSkipped' => null,
            'mail' => null,
            'mailError' => false,
            'attachments' => [],
            'error' => null,
        ];
        $number = $this->connection->fetchOne('SELECT ordernumber FROM s_order WHERE id = ? AND ordernumber IS NOT NULL AND status <> -1', [$orderId]);
        if ($number === false) {
            $item['error'] = ['status' => 404, 'code' => 'not_found', 'detail' => 'Unknown order.'];

            return $item;
        }
        $item['number'] = (string) $number;

        try {
            $template = null;
            if ($statuses !== []) {
                $template = $this->changeStatus($orderId, $statuses);
            }
            if ($type !== null) {
                $existing = $this->documents->existing($orderId, $type['id']);
                if ($existing !== [] && OrderDocuments::isAccounting($type['key'])) {
                    $item['documentSkipped'] = 'accounting_document_exists';
                } elseif ($existing !== [] && !$overwrite) {
                    $item['documentSkipped'] = 'document_exists';
                } else {
                    $item['document'] = $this->createDocument($orderId, $type, $context);
                }
                if ($template === null && $this->connection->fetchOne('SELECT id FROM s_core_config_mails WHERE name = ?', ['document_' . $type['key']]) !== false) {
                    $template = 'document_' . $type['key'];
                }
                if ($attach) {
                    $newest = $this->documents->existing($orderId, $type['id'])[0] ?? null;
                    $item['attachments'] = $newest === null ? [] : [$newest['id']];
                }
            }
            if ($mail) {
                // null without template for the new status, as PUT /orders/{id}/status
                try {
                    $item['mail'] = $this->mails->draft($orderId, $template ?? OrderStatusController::DEFAULT_TEMPLATE);
                } catch (Throwable) {
                    // as for a single order: the rest is saved, only the mail could not be prepared
                    $item['mailError'] = true;
                }
            }
            $item['ok'] = true;
        } catch (ProblemException $exception) {
            $problem = $exception->toArray();
            $item['error'] = ['status' => $exception->getStatus(), 'code' => \is_string($problem['code'] ?? null) ? $problem['code'] : null, 'detail' => \is_string($problem['detail'] ?? null) ? $problem['detail'] : null];
        } catch (Throwable) {
            $item['error'] = ['status' => 500, 'code' => 'failed', 'detail' => 'The order could not be processed.'];
        }

        $row = $this->connection->fetchAssociative('SELECT status, cleared FROM s_order WHERE id = ?', [$orderId]);
        if ($row !== false) {
            $states = $this->labels->forUser($context)->states();
            $item['orderStatus'] = OrderLabels::state($states['state'], (int) $row['status']);
            $item['paymentStatus'] = OrderLabels::state($states['payment'], (int) $row['cleared']);
        }

        return $item;
    }

    /**
     * Sets the statuses through Doctrine (status history with the backend user) and returns the template of the
     * status mail as PUT /orders/{id}/status does, null if nothing changed.
     *
     * @param array<string, int> $statuses
     */
    private function changeStatus(int $orderId, array $statuses): ?string
    {
        $order = $this->models->find(Order::class, $orderId);
        if (!$order instanceof Order) {
            throw ProblemException::notFound('Unknown order.');
        }
        $before = [$order->getOrderStatus()->getId(), $order->getPaymentStatus()->getId()];
        $status = isset($statuses['orderStatusId']) ? $this->models->find(Status::class, $statuses['orderStatusId']) : null;
        if ($status instanceof Status) {
            $order->setOrderStatus($status);
        }
        $status = isset($statuses['paymentStatusId']) ? $this->models->find(Status::class, $statuses['paymentStatusId']) : null;
        if ($status instanceof Status) {
            $order->setPaymentStatus($status);
        }
        $after = [$order->getOrderStatus()->getId(), $order->getPaymentStatus()->getId()];
        $this->models->flush();
        $this->models->clear();

        if ($after[0] !== $before[0]) {
            return 'sORDERSTATEMAIL' . $after[0];
        }
        if ($after[1] !== $before[1]) {
            return 'sORDERSTATEMAIL' . $after[1];
        }

        return null;
    }

    /**
     * Creates a document with the default options of the batch window: date of today, no comment, no voucher. A
     * cancellation takes the number of the newest invoice of the order.
     *
     * @param array{id: int, key: string, name: string} $type
     *
     * @return array{id: int, number: string}
     */
    private function createDocument(int $orderId, array $type, AdminApiContext $context): array
    {
        $invoiceNumber = null;
        if ($type['key'] === OrderDocuments::CANCELLATION) {
            $invoiceNumber = $this->documents->invoiceNumber($orderId);
            if ($invoiceNumber === null) {
                throw new ProblemException(422, 'Unprocessable Content', 'The order has no invoice to cancel.', extensions: ['code' => 'invoice_missing']);
            }
        }
        $documentId = $this->documents->create($orderId, $type['id'], [
            'taxFree' => false,
            'invoiceNumber' => $invoiceNumber,
            'displayDate' => null,
            'deliveryDate' => null,
            'comment' => null,
            'voucherId' => null,
            'forceTaxCheck' => false,
        ], $context);
        $number = $this->connection->fetchOne('SELECT docID FROM s_order_documents WHERE id = ?', [$documentId]);

        return ['id' => $documentId, 'number' => \is_scalar($number) ? (string) $number : ''];
    }

    private function copyAddress(Address $address, Billing|Shipping $target): void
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
            throw new ProblemException(409, 'Conflict', 'The address of the customer account has no country.', extensions: ['code' => 'customer_missing']);
        }
        $target->setCountry($country);
        $target->setState($address->getState());
    }
}
