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
use Nuevo5\AdminApi\Controller\ArticleController;
use Nuevo5\AdminApi\Dashboard\DashboardTask;
use Nuevo5\AdminApi\Dashboard\TaskResult;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Variants below their minimum stock, by the rule of the mail "Lagerbestand" (plugin CronStock) and of the filter
 * "belowStockMin" of the article list, where the link leads.
 */
final class LowStockTask implements DashboardTask
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'low-stock';
    }

    public function position(): int
    {
        return 40;
    }

    public function rights(): array
    {
        return [['articlelist', 'read']];
    }

    public function load(AdminApiContext $context, string $language): TaskResult
    {
        return new TaskResult((int) $this->connection->fetchOne(
            // Beginning with the variants, which hold the condition; MariaDB would read them article by article
            'SELECT STRAIGHT_JOIN COUNT(*) FROM s_articles_details d INNER JOIN s_articles a ON a.id = d.articleID WHERE ' . ArticleController::BELOW_STOCK_MIN
        ));
    }
}
