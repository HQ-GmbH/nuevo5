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

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Migration\MigrationReport;
use Nuevo5\AdminApi\Migration\ShopPages;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Report after the change from Shopware 5 (docs/backend/migration-report.md).
 */
final class MigrationReportController
{
    public function __construct(
        private readonly MigrationReport $report,
        private readonly ShopPages $pages,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/migration-report', methods: ['GET'], name: 'migration_report.read', acl: 'config:read')]
    public function read(Request $request, AdminApiContext $context): array
    {
        return $this->report->read();
    }

    /**
     * Apart from the report: opening the shops can take a while.
     *
     * @return array{shops: list<array{id: int, name: string, url: string, problem: string|null, theme: bool|null}>}
     */
    #[AdminRoute(path: '/migration-report/shops/check', methods: ['POST'], name: 'migration_report.shops.check', acl: 'config:read')]
    public function shops(Request $request, AdminApiContext $context): array
    {
        return ['shops' => $this->pages->check()];
    }
}
