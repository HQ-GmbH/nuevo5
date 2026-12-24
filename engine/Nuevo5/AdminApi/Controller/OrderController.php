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
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ExtraColumns;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Order\OrderDocuments;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Order\Order;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Orders (step C3b1, docs/BACKEND-ARCHITEKTUR.md): list with the columns, filters and search of the order list of the
 * Ext JS backend (Shopware_Controllers_Backend_Order::getListAction), documents of an order, deleting (positions: OrderPositionController).
 *
 * As there, orders without number and cancelled orders (status -1, shown in the module "Abbruch-Analyse") are not
 * part of the list. Privileges of the resource "order": "read" for reading, "delete" for deleting. Deleting goes
 * through Doctrine like the Ext JS backend, so positions, addresses, documents and history go with the order and the
 * stock of the positions is booked back (ProductStockSubscriber). Orders with accounting documents are not deleted
 * (see delete()).
 */
final class OrderController
{
    /**
     * A withdrawal is not done as long as the order (alias "o") is neither cancelled (status 4) nor refunded (payment
     * status 20) and its declaration is not marked as processed (alias "w", WITHDRAWAL_OPEN). Also the rules of the start
     * page (WithdrawalsTask).
     */
    public const WITHDRAWAL_PENDING = 'o.status <> 4 AND o.cleared <> 20';

    public const WITHDRAWAL_OPEN = 'w.processed_at IS NULL';

    private const HAS_OPEN_WITHDRAWAL = 'EXISTS (SELECT 1 FROM s_nuevo5_withdrawal w WHERE w.order_id = o.id AND ' . self::WITHDRAWAL_OPEN . ')';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Key of the document type "delivery note" (s_core_documents.key); the only type an order may be deleted with.
     */
    private const DELIVERY_NOTE = 'delivery_note';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly FilesystemOperator $privateFiles,
        private readonly OrderLabels $labels,
        private readonly ExtraColumns $extraColumns,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'o.id', ListColumn::TYPE_INTEGER),
            new ListColumn('number', 'o.ordernumber', searchable: true),
            new ListColumn('orderTime', 'o.ordertime', ListColumn::TYPE_DATETIME),
            new ListColumn('invoiceAmount', 'o.invoice_amount', filterable: false),
            new ListColumn('transactionId', 'o.transactionID', searchable: true),
            new ListColumn('paymentId', 'o.paymentID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('payment', 'p.description', filterable: false),
            new ListColumn('dispatchId', 'o.dispatchID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('dispatch', 'd.name', filterable: false),
            new ListColumn('shopId', 'o.subshopID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('shop', 's.name', filterable: false),
            new ListColumn('customerId', 'o.userID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('customerNumber', 'u.customernumber', searchable: true),
            new ListColumn('customerGroupKey', 'u.customergroup', sortable: false, operators: ['eq', 'in']),
            new ListColumn('email', 'u.email', searchable: true),
            new ListColumn('lastname', 'ob.lastname', searchable: true),
            new ListColumn('firstname', 'ob.firstname', searchable: true),
            new ListColumn('company', 'ob.company', searchable: true),
            new ListColumn('orderStatusId', 'o.status', ListColumn::TYPE_INTEGER),
            new ListColumn('paymentStatusId', 'o.cleared', ListColumn::TYPE_INTEGER),
            new ListColumn('partnerId', 'o.partnerID', sortable: false, operators: ['eq', 'in']),
            new ListColumn('billingCountryId', 'ob.countryID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('shippingCountryId', 'os.countryID', ListColumn::TYPE_INTEGER, sortable: false),
            // Search fields of the Ext JS backend (Order\Repository::searchOrderIds) that are not shown as columns
            new ListColumn('comment', 'o.comment', sortable: false, filterable: false, searchable: true),
            new ListColumn('customerComment', 'o.customercomment', sortable: false, filterable: false, searchable: true),
            new ListColumn('internalComment', 'o.internalcomment', sortable: false, filterable: false, searchable: true),
            new ListColumn('billingStreet', 'ob.street', sortable: false, filterable: false, searchable: true),
            new ListColumn('billingZipcode', 'ob.zipcode', sortable: false, filterable: false, searchable: true),
            new ListColumn('billingCity', 'ob.city', sortable: false, filterable: false, searchable: true),
            new ListColumn('shippingCompany', 'os.company', sortable: false, filterable: false, searchable: true),
            new ListColumn('shippingFirstname', 'os.firstname', sortable: false, filterable: false, searchable: true),
            new ListColumn('shippingLastname', 'os.lastname', sortable: false, filterable: false, searchable: true),
            new ListColumn('shippingStreet', 'os.street', sortable: false, filterable: false, searchable: true),
            new ListColumn('shippingZipcode', 'os.zipcode', sortable: false, filterable: false, searchable: true),
            new ListColumn('shippingCity', 'os.city', sortable: false, filterable: false, searchable: true),
            new ListColumn('documentNumber', 'doc.docID', sortable: false, filterable: false, searchable: true, exists: 'FROM s_order_documents doc WHERE doc.orderID = o.id'),
            // Filters of the Ext JS backend on the positions
            new ListColumn('articleNumber', 'od.articleordernumber', sortable: false, exists: 'FROM s_order_details od WHERE od.orderID = o.id', operators: ['contains']),
            new ListColumn('supplierId', 'a.supplierID', ListColumn::TYPE_INTEGER, sortable: false, exists: 'FROM s_order_details od INNER JOIN s_articles a ON a.id = od.articleID WHERE od.orderID = o.id', operators: ['eq', 'in']),
            // Orders whose withdrawal (s_nuevo5_withdrawal) still needs an answer
            new ListColumn('openWithdrawal', '(' . self::WITHDRAWAL_PENDING . ' AND ' . self::HAS_OPEN_WITHDRAWAL . ')', ListColumn::TYPE_BOOLEAN, sortable: false),
            // The other orders with a withdrawal: cancelled, refunded or every declaration marked as processed
            new ListColumn('processedWithdrawal', '(EXISTS (SELECT 1 FROM s_nuevo5_withdrawal w WHERE w.order_id = o.id) AND NOT (' . self::WITHDRAWAL_PENDING . ' AND ' . self::HAS_OPEN_WITHDRAWAL . '))', ListColumn::TYPE_BOOLEAN, sortable: false),
        ], '-orderTime', 'o.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int, extensionColumns: list<array{key: string, label: string, type: string, plugin: string, visible: bool}>}
     */
    #[AdminRoute(path: '/orders/schema', methods: ['GET'], name: 'orders.schema', acl: 'order:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe() + ['extensionColumns' => $this->extraColumns->describe('orders', $context)];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null, missingColumns?: list<string>, extensionErrors?: list<string>}}
     */
    #[AdminRoute(path: '/orders', methods: ['GET'], name: 'orders.list', acl: 'order:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort', 'with'])]
    #[ListExport('bestellungen', personalData: true, acl: 'order:export')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'o.id',
                'o.ordernumber',
                'o.ordertime',
                'o.invoice_amount',
                'o.currency',
                'o.transactionID',
                'o.paymentID',
                'p.description AS payment_name',
                'o.dispatchID',
                'd.name AS dispatch_name',
                'o.subshopID',
                's.name AS shop_name',
                'o.userID',
                'u.id AS customer_exists',
                'u.customernumber',
                'u.email',
                'ob.company',
                'ob.firstname',
                'ob.lastname',
                'o.status',
                'o.cleared',
                'o.comment',
                'o.customercomment',
                'o.internalcomment',
                'o.changed'
            )
            ->from('s_order', 'o')
            ->leftJoin('o', 's_user', 'u', 'u.id = o.userID')
            ->leftJoin('o', 's_order_billingaddress', 'ob', 'ob.orderID = o.id')
            ->leftJoin('o', 's_order_shippingaddress', 'os', 'os.orderID = o.id')
            ->leftJoin('o', 's_core_paymentmeans', 'p', 'p.id = o.paymentID')
            ->leftJoin('o', 's_premium_dispatch', 'd', 'd.id = o.dispatchID')
            ->leftJoin('o', 's_core_shops', 's', 's.id = o.subshopID')
            ->where('o.ordernumber IS NOT NULL')
            ->andWhere('o.status <> -1');
        $total = $definition->apply($builder, $query);

        $labels = $this->labels->forUser($context);
        $states = $labels->states();
        $data = [];
        $rows = $builder->executeQuery()->fetchAllAssociative();
        foreach ($rows as $row) {
            $paymentId = (int) $row['paymentID'];
            $dispatchId = (int) $row['dispatchID'];
            $data[] = [
                'id' => (int) $row['id'],
                'number' => (string) $row['ordernumber'],
                'orderTime' => self::text($row['ordertime']),
                'invoiceAmount' => round((float) $row['invoice_amount'], 2),
                'currency' => (string) $row['currency'],
                'transactionId' => self::text($row['transactionID']),
                'payment' => $row['payment_name'] !== null ? ['id' => $paymentId, 'name' => $labels->name('config_payment', $paymentId, (string) $row['payment_name'])] : null,
                'dispatch' => $row['dispatch_name'] !== null ? ['id' => $dispatchId, 'name' => $labels->name('config_dispatch', $dispatchId, (string) $row['dispatch_name'])] : null,
                'shop' => $row['shop_name'] !== null ? ['id' => (int) $row['subshopID'], 'name' => (string) $row['shop_name']] : null,
                'customer' => [
                    'id' => (int) $row['userID'],
                    // the order stays when the customer is deleted
                    'deleted' => $row['customer_exists'] === null,
                    'number' => self::text($row['customernumber']),
                    'email' => self::text($row['email']),
                    'company' => self::text($row['company']),
                    'firstname' => (string) $row['firstname'],
                    'lastname' => (string) $row['lastname'],
                ],
                'orderStatus' => OrderLabels::state($states['state'], (int) $row['status']),
                'paymentStatus' => OrderLabels::state($states['payment'], (int) $row['cleared']),
                'comment' => self::text($row['comment']),
                'customerComment' => self::text($row['customercomment']),
                'internalComment' => self::text($row['internalcomment']),
                // for changing the status from the list (PUT /orders/{id}/status)
                'changed' => $row['changed'] !== null && !str_starts_with((string) $row['changed'], '0000-00-00') ? substr((string) $row['changed'], 0, 19) : null,
            ];
        }

        return $this->extraColumns->add('orders', ListDefinition::result($data, $total, $query, $rows), $request, $context);
    }

    /**
     * Choices for the filters of the list, as the filter panel of the Ext JS backend offers them.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    #[AdminRoute(path: '/orders/filter-options', methods: ['GET'], name: 'orders.filter_options', acl: 'order:read')]
    public function filterOptions(Request $request, AdminApiContext $context): array
    {
        $labels = $this->labels->forUser($context);
        $states = $labels->states();
        $list = static fn (array $names): array => array_map(static fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($names), array_values($names));
        $pairs = static fn (array $rows): array => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']], $rows);

        return [
            // without "cancelled" (-1): those orders are not in the list
            'orderStates' => array_values(array_filter($list($states['state']), static fn (array $state): bool => $state['id'] !== -1)),
            'paymentStates' => $list($states['payment']),
            'payments' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => $labels->name('config_payment', (int) $row['id'], (string) $row['name']), 'active' => (int) $row['active'] === 1],
                $this->connection->fetchAllAssociative('SELECT id, description AS name, active FROM s_core_paymentmeans ORDER BY position, description, id')
            ),
            'dispatches' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => $labels->name('config_dispatch', (int) $row['id'], (string) $row['name']), 'active' => (int) $row['active'] === 1],
                $this->connection->fetchAllAssociative('SELECT id, name, active FROM s_premium_dispatch ORDER BY position, name, id')
            ),
            'shops' => $pairs($this->connection->fetchAllAssociative('SELECT id, name FROM s_core_shops ORDER BY position, name, id')),
            'countries' => $pairs($this->connection->fetchAllAssociative('SELECT id, countryname AS name FROM s_core_countries ORDER BY active DESC, countryname, id')),
            'customerGroups' => array_map(
                static fn (array $row): array => ['key' => (string) $row['groupkey'], 'name' => (string) $row['name']],
                $this->connection->fetchAllAssociative('SELECT groupkey, description AS name FROM s_core_customergroups ORDER BY description, id')
            ),
            'suppliers' => $pairs($this->connection->fetchAllAssociative('SELECT id, name FROM s_articles_supplier ORDER BY name, id')),
            // partners that occur in orders, as getPartnersAction of the Ext JS backend
            'partners' => array_map(
                static fn (array $row): array => ['id' => (string) $row['id'], 'name' => (string) $row['name']],
                $this->connection->fetchAllAssociative(
                    "SELECT o.partnerID AS id, MAX(IFNULL(pa.company, o.partnerID)) AS name
                     FROM s_order o LEFT JOIN s_emarketing_partner pa ON pa.idcode = o.partnerID
                     WHERE o.partnerID IS NOT NULL AND o.partnerID <> ''
                     GROUP BY o.partnerID ORDER BY name"
                )
            ),
        ];
    }

    /**
     * Documents of an order (invoice, delivery note, …), newest first. "accounting" marks the documents that are kept
     * (everything but delivery notes, see OrderDocuments); opening, creating and deleting: OrderDocumentController.
     *
     * @return array{items: list<array{id: int, date: string, type: array{id: int, key: string|null, name: string}, number: string, amount: float, accounting: bool}>}
     */
    #[AdminRoute(path: '/orders/{id}/documents', methods: ['GET'], name: 'orders.documents', acl: 'order:read', requirements: self::ID)]
    public function documents(Request $request, AdminApiContext $context): array
    {
        $id = $this->order($request);
        $labels = $this->labels->forUser($context);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT doc.id, doc.date, doc.type, t.`key` AS type_key, t.name AS type_name, doc.docID, doc.amount
             FROM s_order_documents doc
             LEFT JOIN s_core_documents t ON t.id = doc.type
             WHERE doc.orderID = ?
             ORDER BY doc.date DESC, doc.id DESC',
            [$id]
        );

        return ['items' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'date' => (string) $row['date'],
            'type' => [
                'id' => (int) $row['type'],
                'key' => $row['type_key'] === null ? null : (string) $row['type_key'],
                'name' => $labels->name('documents', (int) $row['type'], (string) ($row['type_name'] ?? $row['type'])),
            ],
            'number' => (string) $row['docID'],
            'amount' => round((float) $row['amount'], 2),
            'accounting' => OrderDocuments::isAccounting($row['type_key'] === null ? null : (string) $row['type_key']),
        ], $rows)];
    }

    /**
     * Deletes an order as the Ext JS backend does, but only while it has no document other than delivery notes.
     *
     * Invoices, credit notes and cancellations are accounting records that must be kept (GoBD, § 147 AO, § 14b UStG);
     * documents of custom types count as such too, because their purpose is unknown. An order with one of them is
     * refused with 409 (`code: accounting_documents`); it has to be cancelled instead. Unlike the Ext JS backend, the
     * PDF files of the delivery notes of a deleted order are deleted too, so that no file stays behind that no order
     * refers to.
     */
    #[AdminRoute(path: '/orders/{id}', methods: ['DELETE'], name: 'orders.delete', acl: 'order:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = $this->order($request);
        $order = $this->models->find(Order::class, $id);
        if (!$order instanceof Order) {
            throw ProblemException::notFound('Unknown order.');
        }
        $kept = $this->connection->fetchFirstColumn(
            'SELECT doc.docID
             FROM s_order_documents doc
             LEFT JOIN s_core_documents t ON t.id = doc.type
             WHERE doc.orderID = ? AND (t.`key` IS NULL OR t.`key` <> ?)
             ORDER BY doc.date, doc.id',
            [$id, self::DELIVERY_NOTE]
        );
        if ($kept !== []) {
            throw new ProblemException(409, 'Conflict', 'An order with invoices, credit notes, cancellations or other accounting documents cannot be deleted. Cancel it instead.', extensions: [
                'code' => 'accounting_documents',
                'documents' => array_map(static fn ($number): string => (string) $number, $kept),
            ]);
        }
        $hashes = $this->connection->fetchFirstColumn('SELECT hash FROM s_order_documents WHERE orderID = ?', [$id]);
        $this->models->remove($order);
        $this->models->flush();
        foreach ($hashes as $hash) {
            $file = sprintf('documents/%s.pdf', basename((string) $hash));
            if ((string) $hash !== '' && $this->privateFiles->fileExists($file)) {
                $this->privateFiles->delete($file);
            }
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Id of an order of the list (with number, not cancelled), else 404.
     */
    private function order(Request $request): int
    {
        $id = (int) $request->attributes->get('id');
        $found = $this->connection->fetchOne('SELECT id FROM s_order WHERE id = ? AND ordernumber IS NOT NULL AND status <> -1', [$id]);
        if ($found === false) {
            throw ProblemException::notFound('Unknown order.');
        }

        return $id;
    }

    private static function text(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
