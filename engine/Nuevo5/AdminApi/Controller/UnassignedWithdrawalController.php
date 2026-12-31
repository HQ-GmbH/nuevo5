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
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Withdrawal\WithdrawalAssignmentException;
use Nuevo5\Components\Withdrawal\WithdrawalService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Withdrawals without an order (docs/backend/orders.md): the storefront accepts every declaration, also with a mistyped
 * order number, and does not say whether the order exists. Here the shop finds these declarations, marks them as processed
 * or assigns them to an order. Also those whose order was deleted later.
 *
 * Privileges of the resource "order": "read", "update" for changes and "export" for the export.
 */
final class UnassignedWithdrawalController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly WithdrawalService $withdrawals,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'w.id', ListColumn::TYPE_INTEGER),
            new ListColumn('receivedAt', 'w.received_at', ListColumn::TYPE_DATETIME),
            new ListColumn('orderNumber', 'w.order_number', searchable: true),
            new ListColumn('name', 'w.name', searchable: true),
            new ListColumn('email', 'w.email', searchable: true),
            new ListColumn('scope', 'w.scope', sortable: false, searchable: true, operators: ['contains']),
            new ListColumn('shopId', 'w.shop_id', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('processed', '(w.processed_at IS NOT NULL)', ListColumn::TYPE_BOOLEAN),
        ], '-receivedAt', 'w.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/orders/withdrawals/schema', methods: ['GET'], name: 'orders.unassigned_withdrawals.schema', acl: 'order:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/orders/withdrawals', methods: ['GET'], name: 'orders.unassigned_withdrawals.list', acl: 'order:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('widerrufe-ohne-bestellung', personalData: true, acl: 'order:export')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('w.id')
            ->from('s_nuevo5_withdrawal', 'w')
            ->where('w.order_id IS NULL');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        $withdrawals = array_column($this->withdrawals->byIds(array_map(static fn (array $row): int => (int) $row['id'], $rows)), null, 'id');
        $shops = $this->connection->fetchAllKeyValue('SELECT id, name FROM s_core_shops');
        $data = [];
        foreach ($rows as $row) {
            if (isset($withdrawals[(int) $row['id']])) {
                $data[] = self::present($withdrawals[(int) $row['id']], $shops);
            }
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Marks a withdrawal as processed or as open again.
     *
     * @return array<string, mixed> the withdrawal
     */
    #[AdminRoute(path: '/orders/withdrawals/{id}', methods: ['PUT'], name: 'orders.unassigned_withdrawals.update', acl: 'order:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $processed = OrderWithdrawalController::processed($request);
        $withdrawal = $this->withdrawals->markProcessed((int) $request->attributes->get('id'), null, $processed, OrderWithdrawalController::userName($context));
        if ($withdrawal === null) {
            throw ProblemException::notFound('Unknown withdrawal, or it belongs to an order.');
        }

        return self::present($withdrawal, $this->connection->fetchAllKeyValue('SELECT id, name FROM s_core_shops'));
    }

    /**
     * Orders the withdrawal may belong to.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/orders/withdrawals/{id}/suggestions', methods: ['GET'], name: 'orders.unassigned_withdrawals.suggestions', acl: 'order:read', requirements: self::ID)]
    public function suggestions(Request $request, AdminApiContext $context): array
    {
        $items = $this->withdrawals->suggestions((int) $request->attributes->get('id'));
        if ($items === null) {
            throw ProblemException::notFound('Unknown withdrawal, or it belongs to an order.');
        }

        return ['items' => $items];
    }

    /**
     * Assigns the withdrawal to an order; it leaves this list and is shown at the order.
     *
     * @return array{id: int, orderId: int}
     */
    #[AdminRoute(path: '/orders/withdrawals/{id}/assign', methods: ['POST'], name: 'orders.unassigned_withdrawals.assign', acl: 'order:update', requirements: self::ID)]
    public function assign(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if ($name !== 'orderId') {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $orderId = $body['orderId'] ?? null;
        if (!\is_int($orderId) || $orderId < 1) {
            $errors[] = ['field' => 'orderId', 'code' => $orderId === null ? 'required' : 'type'];
        }
        if ($errors !== [] || !\is_int($orderId)) {
            throw ProblemException::invalidFields($errors);
        }

        $id = (int) $request->attributes->get('id');
        try {
            $this->withdrawals->assign($id, $orderId, OrderWithdrawalController::userName($context));
        } catch (WithdrawalAssignmentException $exception) {
            throw match ($exception->getMessage()) {
                WithdrawalAssignmentException::UNKNOWN_ORDER => ProblemException::invalidFields([['field' => 'orderId', 'code' => 'not_found']]),
                WithdrawalAssignmentException::ALREADY_ASSIGNED => new ProblemException(409, 'Conflict', 'The withdrawal belongs to an order already.', extensions: ['code' => 'already_assigned']),
                default => ProblemException::notFound('Unknown withdrawal.'),
            };
        }

        return ['id' => $id, 'orderId' => $orderId];
    }

    /**
     * @param array<string, mixed>     $withdrawal
     * @param array<int|string, mixed> $shops      names by id
     *
     * @return array<string, mixed>
     */
    private static function present(array $withdrawal, array $shops): array
    {
        return [
            'id' => $withdrawal['id'],
            'receivedAt' => $withdrawal['receivedAt'],
            'orderNumber' => $withdrawal['orderNumber'],
            'name' => $withdrawal['name'],
            'email' => $withdrawal['email'],
            'scope' => $withdrawal['scope'],
            'positions' => $withdrawal['positions'],
            'shopId' => $withdrawal['shopId'],
            'shop' => $withdrawal['shopId'] !== null && isset($shops[$withdrawal['shopId']]) ? (string) $shops[$withdrawal['shopId']] : null,
            'receiptSentAt' => $withdrawal['receiptSentAt'],
            'processed' => $withdrawal['processedAt'] !== null,
            'processedAt' => $withdrawal['processedAt'],
            'processedBy' => $withdrawal['processedBy'],
        ];
    }
}
