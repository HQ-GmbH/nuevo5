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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Withdrawal\WithdrawalService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Withdrawals of an order received through the withdrawal function of the storefront (§ 356a BGB,
 * docs/ROADMAP.md R1): content of the declaration, time of receipt and whether the acknowledgement was sent.
 *
 * Privilege "read" of the resource "order".
 */
final class OrderWithdrawalController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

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

        $items = [];
        foreach ($this->withdrawals->forOrder($id) as $withdrawal) {
            $items[] = [
                'id' => $withdrawal['id'],
                'receivedAt' => $withdrawal['receivedAt'],
                'name' => $withdrawal['name'],
                'email' => $withdrawal['email'],
                'orderNumber' => $withdrawal['orderNumber'],
                'scope' => $withdrawal['scope'],
                'positions' => $withdrawal['positions'],
                'receiptSentAt' => $withdrawal['receiptSentAt'],
            ];
        }

        return ['items' => $items];
    }
}
