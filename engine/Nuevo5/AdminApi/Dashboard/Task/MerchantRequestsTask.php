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
use Nuevo5\AdminApi\Customer\MerchantRequests;
use Nuevo5\AdminApi\Dashboard\DashboardTask;
use Nuevo5\AdminApi\Dashboard\TaskResult;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Customers who asked for a merchant group; with a single one the text names it.
 */
final class MerchantRequestsTask implements DashboardTask
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'merchant-requests';
    }

    public function position(): int
    {
        return 60;
    }

    public function rights(): array
    {
        return MerchantRequests::RIGHTS;
    }

    public function load(AdminApiContext $context, string $language): TaskResult
    {
        $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user u WHERE ' . MerchantRequests::OPEN);
        $name = $count === 1 ? $this->connection->fetchOne(
            "SELECT COALESCE(NULLIF(TRIM(a.company), ''), TRIM(CONCAT(u.firstname, ' ', u.lastname)), u.email)
             FROM s_user u LEFT JOIN s_user_addresses a ON a.id = u.default_billing_address_id WHERE " . MerchantRequests::OPEN . ' LIMIT 1'
        ) : null;

        return new TaskResult($count, ['name' => \is_string($name) && $name !== '' ? $name : null]);
    }
}
