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
 * Orders that are paid completely (12) and ready for delivery (5).
 */
final class ShipOrdersTask implements DashboardTask
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'ship-orders';
    }

    public function position(): int
    {
        return 10;
    }

    public function rights(): array
    {
        return [['order', 'read']];
    }

    public function load(AdminApiContext $context, string $language): TaskResult
    {
        return new TaskResult((int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order WHERE status = 5 AND cleared = 12 AND ordernumber IS NOT NULL'));
    }
}
