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
 * Reviews that are not visible in the shop yet.
 */
final class ReviewsTask implements DashboardTask
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public static function count(Connection $connection): int
    {
        return (int) $connection->fetchOne('SELECT COUNT(*) FROM s_articles_vote v INNER JOIN s_articles a ON a.id = v.articleID WHERE v.active = 0');
    }

    public function name(): string
    {
        return 'reviews';
    }

    public function position(): int
    {
        return 50;
    }

    public function rights(): array
    {
        return [['vote', 'read']];
    }

    public function load(AdminApiContext $context, string $language): TaskResult
    {
        return new TaskResult(self::count($this->connection));
    }
}
