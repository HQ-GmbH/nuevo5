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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Withdrawal\WithdrawalService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Withdrawals of an order received through the withdrawal function of the storefront (§ 356a BGB,
 * docs/ROADMAP.md R1): content of the declaration, time of receipt, whether the acknowledgement was sent, and whether the shop
 * has processed it.
 *
 * Privileges of the resource "order": "read", and "update" for marking a withdrawal as processed.
 */
final class OrderWithdrawalController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const FIELDS = ['id', 'receivedAt', 'name', 'email', 'orderNumber', 'scope', 'positions', 'receiptSentAt', 'processedAt', 'processedBy', 'assignedAt', 'assignedBy'];

    public function __construct(
        private readonly Connection $connection,
        private readonly WithdrawalService $withdrawals,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/orders/{id}/withdrawals', methods: ['GET'], name: 'orders.withdrawals', acl: 'order:read', requirements: self::ID)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT id FROM s_order WHERE id = ? AND ordernumber IS NOT NULL', [$id]) === false) {
            throw ProblemException::notFound('Unknown order.');
        }

        return ['items' => array_map(self::present(...), $this->withdrawals->forOrder($id))];
    }

    /**
     * Takes the assignment of a withdrawal by hand back: it is in the list of withdrawals without an order again. Those
     * matched on receipt cannot be separated from their order (404).
     *
     * @return array<string, mixed> the withdrawal
     */
    #[AdminRoute(path: '/orders/{id}/withdrawals/{withdrawalId}/unassign', methods: ['POST'], name: 'orders.withdrawals.unassign', acl: 'order:update', requirements: self::ID + ['withdrawalId' => '[1-9][0-9]{0,9}'])]
    public function unassign(Request $request, AdminApiContext $context): array
    {
        $withdrawal = $this->withdrawals->unassign((int) $request->attributes->get('withdrawalId'), (int) $request->attributes->get('id'));
        if ($withdrawal === null) {
            throw ProblemException::notFound('Unknown withdrawal, or not assigned by hand.');
        }

        return self::present($withdrawal);
    }

    /**
     * Marks a withdrawal as processed or as open again; the order itself stays as it is.
     *
     * @return array<string, mixed> the withdrawal
     */
    #[AdminRoute(path: '/orders/{id}/withdrawals/{withdrawalId}', methods: ['PUT'], name: 'orders.withdrawals.update', acl: 'order:update', requirements: self::ID + ['withdrawalId' => '[1-9][0-9]{0,9}'])]
    public function update(Request $request, AdminApiContext $context): array
    {
        $processed = self::processed($request);
        $withdrawal = $this->withdrawals->markProcessed(
            (int) $request->attributes->get('withdrawalId'),
            (int) $request->attributes->get('id'),
            $processed,
            self::userName($context)
        );
        if ($withdrawal === null) {
            throw ProblemException::notFound('Unknown withdrawal.');
        }

        return self::present($withdrawal);
    }

    /**
     * The field "processed", the only one of the body.
     */
    public static function processed(Request $request): bool
    {
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if ($name !== 'processed') {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $processed = $body['processed'] ?? null;
        if (!\is_bool($processed)) {
            $errors[] = ['field' => 'processed', 'code' => \array_key_exists('processed', $body) ? 'type' : 'required'];
        }
        if ($errors !== [] || !\is_bool($processed)) {
            throw ProblemException::invalidFields($errors);
        }

        return $processed;
    }

    public static function userName(AdminApiContext $context): string
    {
        $identity = $context->getIdentity();

        return (string) ($identity->name ?? $identity->username ?? '');
    }

    /**
     * @param array<string, mixed> $withdrawal
     *
     * @return array<string, mixed>
     */
    private static function present(array $withdrawal): array
    {
        return array_intersect_key($withdrawal, array_flip(self::FIELDS));
    }
}
