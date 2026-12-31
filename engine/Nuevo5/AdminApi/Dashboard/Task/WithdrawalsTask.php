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

namespace Nuevo5\AdminApi\Dashboard\Task;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Controller\OrderController;
use Nuevo5\AdminApi\Dashboard\DashboardTask;
use Nuevo5\AdminApi\Dashboard\TaskResult;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Orders with a withdrawal that is not done yet: neither marked as processed nor the order cancelled or refunded. The same
 * rule as the filter "openWithdrawal" of the order list, where the link leads. Withdrawals without a matching order
 * are counted by UnassignedWithdrawalsTask.
 */
final class WithdrawalsTask implements DashboardTask
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'withdrawals';
    }

    public function position(): int
    {
        return 30;
    }

    public function rights(): array
    {
        return [['order', 'read']];
    }

    public function load(AdminApiContext $context, string $language): TaskResult
    {
        $row = $this->connection->fetchAssociative(
            'SELECT COUNT(DISTINCT o.id) AS waiting, MIN(w.received_at) AS oldest
             FROM s_nuevo5_withdrawal w INNER JOIN s_order o ON o.id = w.order_id
             WHERE o.ordernumber IS NOT NULL AND o.status <> -1 AND ' . OrderController::WITHDRAWAL_PENDING . ' AND ' . OrderController::WITHDRAWAL_OPEN
        );

        return new TaskResult((int) ($row['waiting'] ?? 0), ['oldest' => isset($row['oldest']) ? (string) $row['oldest'] : null]);
    }
}
