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
use Nuevo5\AdminApi\Dashboard\DashboardTask;
use Nuevo5\AdminApi\Dashboard\TaskResult;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Open withdrawals without an order, e.g. after a typing error in the order number: the same rows as the list of these
 * withdrawals with the view "open", where the link leads. Those with an order are counted by WithdrawalsTask.
 */
final class UnassignedWithdrawalsTask implements DashboardTask
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'unassigned-withdrawals';
    }

    public function position(): int
    {
        return 32;
    }

    public function rights(): array
    {
        return [['order', 'read']];
    }

    public function load(AdminApiContext $context, string $language): TaskResult
    {
        $row = $this->connection->fetchAssociative('SELECT COUNT(*) AS waiting, MIN(received_at) AS oldest FROM s_nuevo5_withdrawal WHERE order_id IS NULL AND processed_at IS NULL');

        return new TaskResult((int) ($row['waiting'] ?? 0), ['oldest' => isset($row['oldest']) ? (string) $row['oldest'] : null]);
    }
}
