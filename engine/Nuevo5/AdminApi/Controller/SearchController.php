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
use Nuevo5\AdminApi\GlobalSearch\GlobalSearch;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Global search over articles, customers, orders, settings and what plugins add. The rights belong to the groups: a group
 * without a right is neither searched nor named in the answer.
 */
final class SearchController
{
    public function __construct(private readonly GlobalSearch $search)
    {
    }

    /**
     * @return array{groups: list<array{name: string, plugin: string|null, failed: bool, items: list<array<string, mixed>>}>}
     */
    #[AdminRoute(path: '/search', methods: ['GET'], name: 'search', acl: AdminRoute::ACL_AUTHENTICATED, query: ['q'])]
    public function search(Request $request, AdminApiContext $context): array
    {
        $term = QueryValue::text($request, 'q', GlobalSearch::MAX_LENGTH) ?? '';

        return ['groups' => $this->search->search($term, $context, DashboardController::language($context))];
    }
}
