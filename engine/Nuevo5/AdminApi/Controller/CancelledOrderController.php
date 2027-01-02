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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Order\CancelledOrderContact;
use Nuevo5\AdminApi\Order\CancelledOrders;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Orders that were not completed in the checkout (status -1, docs/backend/cancelled-orders.md): list, details, converting,
 * deleting and mails to the customer. Takes over the tab "Orders" of the classic module "canceled_order"; its figures are
 * reports (Nuevo5\AdminApi\Report\Core\CancelledOrdersReport and the following).
 *
 * Privileges: "canceledorder" "read", "export", "update" (mails) and "delete"; converting needs "order" "update" and "canceledorder"
 * "read".
 *
 * @phpstan-type Customer array{id: int, email: string, company: string|null, firstname: string, lastname: string}
 */
final class CancelledOrderController
{
    /**
     * Orders deleted with one request.
     */
    public const MAX_IDS = 100;

    /**
     * Language shop of the order, as in the reports
     */
    private const SHOP = 'CAST(o.language AS UNSIGNED)';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * The checkout keeps the order of a visitor in the same way until it is completed.
     */
    private const RUNNING_MINUTES = 60;

    private const OTHER_ORDERS_DAYS = 90;

    public function __construct(
        private readonly Connection $connection,
        private readonly CancelledOrders $orders,
        private readonly CancelledOrderContact $contact,
        private readonly OrderLabels $labels,
    ) {
    }

    public static function definition(string $language = 'en'): ListDefinition
    {
        $texts = $language === 'de'
            ? ['none' => 'Keine E-Mail', 'question' => 'Rückfrage gesendet', 'voucher' => 'Gutschein gesendet', 'both' => 'Rückfrage und Gutschein gesendet']
            : ['none' => 'No e-mail', 'question' => 'Question sent', 'voucher' => 'Voucher sent', 'both' => 'Question and voucher sent'];
        $options = [];
        foreach ($texts as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }

        return new ListDefinition([
            new ListColumn('id', 'o.id', ListColumn::TYPE_INTEGER),
            new ListColumn('orderTime', 'o.ordertime', ListColumn::TYPE_DATETIME),
            new ListColumn('invoiceAmount', 'o.invoice_amount', ListColumn::TYPE_DECIMAL),
            new ListColumn('paymentId', 'o.paymentID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('payment', 'p.description', filterable: false, searchable: true),
            new ListColumn('shopId', self::SHOP, ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('customerId', 'o.userID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('email', 'u.email', searchable: true),
            new ListColumn('lastname', 'ua.lastname', searchable: true),
            new ListColumn('firstname', 'ua.firstname', searchable: true),
            new ListColumn('company', 'ua.company', searchable: true),
            new ListColumn('transactionId', 'o.transactionID', searchable: true),
            new ListColumn('deviceType', "COALESCE(o.deviceType, '')"),
            new ListColumn('contact', CancelledOrderContact::stateExpression('o.comment'), sortable: false, operators: ['eq', 'in'], options: $options),
        ], '-orderTime', 'o.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/orders/cancelled/schema', methods: ['GET'], name: 'orders.cancelled.schema', acl: 'canceledorder:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition(DashboardController::language($context))->describe();
    }

    /**
     * The customer is shown with the default billing address of the account, because such orders have no addresses of
     * their own.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/orders/cancelled', methods: ['GET'], name: 'orders.cancelled', acl: 'canceledorder:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('abgebrochene-bestellungen', personalData: true, acl: 'canceledorder:export')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(...self::columns())
            ->from('s_order', 'o')
            ->leftJoin('o', 's_user', 'u', 'u.id = o.userID')
            ->leftJoin('u', 's_user_addresses', 'ua', 'ua.id = u.default_billing_address_id')
            ->leftJoin('o', 's_core_paymentmeans', 'p', 'p.id = o.paymentID')
            ->leftJoin('o', 's_core_shops', 's', 's.id = ' . self::SHOP)
            ->where('o.status = -1');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $labels = $this->labels->forUser($context);

        return ListDefinition::result(array_map(static fn (array $row): array => self::order($row, $labels), $rows), $total, $query, $rows);
    }

    /**
     * One cancelled order with its positions and what the customer has already received.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/cancelled/{id}', methods: ['GET'], name: 'orders.cancelled.detail', acl: 'canceledorder:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        $row = $this->row($request);
        $id = (int) $row['id'];
        $comment = (string) $row['comment'];
        $positions = $this->connection->fetchAllAssociative(
            'SELECT d.id, d.name, d.articleordernumber, d.quantity, d.price, d.modus, a.id AS article_id
             FROM s_order_details d LEFT JOIN s_articles a ON a.id = d.articleID AND d.modus = 0
             WHERE d.orderID = ? ORDER BY d.id',
            [$id]
        );

        return self::order($row, $this->labels->forUser($context)) + [
            'shipping' => round((float) $row['invoice_shipping'], 2),
            // Prices of the positions are net prices, e.g. for dealers
            'net' => (int) $row['net'] === 1 || (int) $row['taxfree'] === 1,
            'items' => array_map(static fn (array $position): array => [
                'id' => (int) $position['id'],
                'number' => (string) $position['articleordernumber'],
                'name' => (string) $position['name'],
                'articleId' => $position['article_id'] === null ? null : (int) $position['article_id'],
                'quantity' => (int) $position['quantity'],
                'price' => round((float) $position['price'], 2),
                'total' => round((float) $position['price'] * (int) $position['quantity'], 2),
            ], $positions),
            'comment' => CancelledOrderContact::commentWithoutMarks($comment),
            'customerComment' => (string) $row['customercomment'],
            'running' => \is_string($row['ordertime']) && $row['ordertime'] > date('Y-m-d H:i:s', time() - self::RUNNING_MINUTES * 60),
            'possibleContacts' => $row['customer_exists'] === null ? [] : CancelledOrderContact::possible(CancelledOrderContact::sent($comment)),
            'otherContactedOrders' => $row['customer_exists'] === null ? 0 : (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM s_order o WHERE o.userID = ? AND o.status = -1 AND o.id <> ? AND o.ordertime >= ? AND ' . CancelledOrderContact::stateExpression('o.comment') . " <> 'none'",
                [(int) $row['userID'], $id, date('Y-m-d', time() - self::OTHER_ORDERS_DAYS * 86400)]
            ),
        ];
    }

    /**
     * Converts a cancelled order into a regular order with the next order number and status "in progress"; the addresses
     * come from the customer account if the order has none. "refreshInStock": true takes the quantities from the stock; 409
     * with code "not_enough_stock" and the product numbers if a product on sale would drop below zero. 409 with code
     * "customer_missing" without customer account or billing address, with code "negative_amount" for a total below zero.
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
        $errors = self::unknownFields($body, ['refreshInStock']);
        $refresh = $body['refreshInStock'] ?? false;
        if (!\is_bool($refresh)) {
            $errors[] = ['field' => 'refreshInStock', 'code' => 'type'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $id = (int) $request->attributes->get('id');

        return ['id' => $id, 'number' => $this->orders->convert($id, $refresh === true)];
    }

    #[AdminRoute(path: '/orders/cancelled/{id}', methods: ['DELETE'], name: 'orders.cancelled.delete', acl: 'canceledorder:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $result = $this->orders->delete((int) $request->attributes->get('id'));
        if ($result === 'missing') {
            throw ProblemException::notFound('Unknown cancelled order.');
        }
        if ($result === 'accounting_documents') {
            throw new ProblemException(409, 'Conflict', 'The order has accounting documents and cannot be deleted.', extensions: ['code' => 'accounting_documents']);
        }

        return ResponseFactory::noContent();
    }

    /**
     * Deletes several orders. Those that are no longer cancelled or have accounting documents stay.
     *
     * @return array{deleted: int, kept: list<int>}
     */
    #[AdminRoute(path: '/orders/cancelled/delete', methods: ['POST'], name: 'orders.cancelled.delete_many', acl: 'canceledorder:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $ids = JsonBody::ids(JsonBody::decode($request), self::MAX_IDS);
        $kept = array_values(array_filter($ids, fn (int $id): bool => $this->orders->delete($id) !== 'deleted'));

        return ['deleted' => \count($ids) - \count($kept), 'kept' => $kept];
    }

    /**
     * Vouchers that can be sent to the customer of the order.
     *
     * @return array{data: list<array{id: int, name: string, value: float, percental: bool, minimumCharge: float, validFrom: string|null, validTo: string|null, free: bool}>, currency: string}
     */
    #[AdminRoute(path: '/orders/cancelled/{id}/vouchers', methods: ['GET'], name: 'orders.cancelled.vouchers', acl: 'canceledorder:update', requirements: self::ID)]
    public function vouchers(Request $request, AdminApiContext $context): array
    {
        $row = $this->row($request);

        return [
            'data' => $row['customer_exists'] === null ? [] : $this->contact->vouchers((int) $row['userID'], (int) $row['language']),
            // Values of vouchers are in the default currency
            'currency' => (string) $this->connection->fetchOne('SELECT currency FROM s_core_currencies ORDER BY standard DESC, position, id LIMIT 1'),
        ];
    }

    /**
     * The mail as the customer would get it, with an example code instead of the voucher code. Nothing is sent or reserved.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/orders/cancelled/{id}/contact/preview', methods: ['POST'], name: 'orders.cancelled.contact.preview', acl: 'canceledorder:update', requirements: self::ID)]
    public function preview(Request $request, AdminApiContext $context): array
    {
        ['type' => $type, 'voucherId' => $voucherId] = self::contactInput(JsonBody::decode($request), false);
        $row = $this->row($request);
        $voucher = $voucherId === null ? null : $this->contact->vouchers((int) $row['userID'], (int) $row['language'], $voucherId)[0] ?? null;
        if ($voucherId !== null && $voucher === null) {
            throw new ProblemException(409, 'Conflict', 'The voucher is not valid for this customer or has no free code left.', extensions: ['code' => 'voucher_unavailable']);
        }

        return ['to' => (string) $row['email']] + $this->contact->preview($type, (int) $row['language'], $voucher);
    }

    /**
     * Sends the question for the reason or a voucher to the address of the customer account, each only once per order.
     * "consent" must be true: advertising by e-mail needs the consent of the customer, which the shop cannot know.
     *
     * @return array{contact: string}
     */
    #[AdminRoute(path: '/orders/cancelled/{id}/contact', methods: ['POST'], name: 'orders.cancelled.contact', acl: 'canceledorder:update', requirements: self::ID)]
    public function contact(Request $request, AdminApiContext $context): array
    {
        ['type' => $type, 'voucherId' => $voucherId] = self::contactInput(JsonBody::decode($request), true);
        $id = (int) $request->attributes->get('id');
        $this->contact->send($id, $type, $voucherId);

        return ['contact' => (string) $this->connection->fetchOne('SELECT ' . CancelledOrderContact::stateExpression('comment') . ' FROM s_order WHERE id = ?', [$id])];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{type: 'question'|'voucher', voucherId: int|null}
     */
    private static function contactInput(array $body, bool $withConsent): array
    {
        $errors = self::unknownFields($body, $withConsent ? ['type', 'voucherId', 'consent'] : ['type', 'voucherId']);
        $type = $body['type'] ?? null;
        $voucherId = $body['voucherId'] ?? null;
        if ($type !== CancelledOrderContact::QUESTION && $type !== CancelledOrderContact::VOUCHER) {
            $errors[] = ['field' => 'type', 'code' => $type === null ? 'required' : 'option'];
        }
        if ($type === CancelledOrderContact::VOUCHER && (!\is_int($voucherId) || $voucherId < 1)) {
            $errors[] = ['field' => 'voucherId', 'code' => $voucherId === null ? 'required' : 'type'];
        }
        if ($type === CancelledOrderContact::QUESTION && $voucherId !== null) {
            $errors[] = ['field' => 'voucherId', 'code' => 'unknown'];
        }
        if ($withConsent && ($body['consent'] ?? null) !== true) {
            $errors[] = ['field' => 'consent', 'code' => 'required'];
        }
        if ($errors !== [] || ($type !== CancelledOrderContact::QUESTION && $type !== CancelledOrderContact::VOUCHER)) {
            throw ProblemException::invalidFields($errors);
        }

        return ['type' => $type, 'voucherId' => \is_int($voucherId) ? $voucherId : null];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $known
     *
     * @return list<array{field: string, code: string}>
     */
    private static function unknownFields(array $body, array $known): array
    {
        return array_map(static fn (string $name): array => ['field' => $name, 'code' => 'unknown'], array_values(array_diff(array_map(strval(...), array_keys($body)), $known)));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Request $request): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT ' . implode(', ', self::columns()) . ', o.language, o.invoice_shipping, o.net, o.taxfree, o.comment, o.customercomment
             FROM s_order o
             LEFT JOIN s_user u ON u.id = o.userID
             LEFT JOIN s_user_addresses ua ON ua.id = u.default_billing_address_id
             LEFT JOIN s_core_paymentmeans p ON p.id = o.paymentID
             LEFT JOIN s_core_shops s ON s.id = ' . self::SHOP . '
             WHERE o.id = ? AND o.status = -1',
            [(int) $request->attributes->get('id')]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown cancelled order.');
        }

        return $row;
    }

    /**
     * @return list<string>
     */
    private static function columns(): array
    {
        return [
            'o.id',
            'o.ordertime',
            'o.invoice_amount',
            'o.currency',
            'o.paymentID',
            'p.description AS payment_name',
            's.id AS shop_id',
            's.name AS shop_name',
            'o.userID',
            'u.id AS customer_exists',
            'u.email',
            'ua.company',
            'ua.firstname',
            'ua.lastname',
            'o.transactionID',
            'o.deviceType',
            CancelledOrderContact::stateExpression('o.comment') . ' AS contact',
            '(SELECT COUNT(*) FROM s_order_details od WHERE od.orderID = o.id) AS positions',
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: int, orderTime: string|null, invoiceAmount: float, currency: string, payment: array{id: int, name: string}|null, shop: array{id: int, name: string}|null, customer: Customer|null, positions: int, transactionId: string, deviceType: string, contact: string, questionSent: bool, voucherSent: bool}
     */
    private static function order(array $row, OrderLabels $labels): array
    {
        $paymentId = (int) $row['paymentID'];

        return [
            'id' => (int) $row['id'],
            'orderTime' => \is_string($row['ordertime']) ? substr($row['ordertime'], 0, 19) : null,
            'invoiceAmount' => round((float) $row['invoice_amount'], 2),
            'currency' => (string) $row['currency'],
            'payment' => $row['payment_name'] !== null ? ['id' => $paymentId, 'name' => $labels->name('config_payment', $paymentId, (string) $row['payment_name'])] : null,
            'shop' => $row['shop_name'] !== null ? ['id' => (int) $row['shop_id'], 'name' => (string) $row['shop_name']] : null,
            'customer' => $row['customer_exists'] === null ? null : [
                'id' => (int) $row['userID'],
                'email' => (string) $row['email'],
                'company' => $row['company'] === null || $row['company'] === '' ? null : (string) $row['company'],
                'firstname' => (string) $row['firstname'],
                'lastname' => (string) $row['lastname'],
            ],
            'positions' => (int) $row['positions'],
            'transactionId' => (string) $row['transactionID'],
            'deviceType' => (string) $row['deviceType'],
            'contact' => (string) $row['contact'],
            // The same as yes and no, for exports
            'questionSent' => \in_array($row['contact'], ['question', 'both'], true),
            'voucherSent' => \in_array($row['contact'], ['voucher', 'both'], true),
        ];
    }
}
