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
use Nuevo5\AdminApi\Category\CategoryTree;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Category tree and search for the modules of the new backend (docs/admin-api/categories.md). The answers are those
 * of /v1/articles/category-tree and /category-search, which stay for users with "article:read" only.
 */
final class CategoryTreeController
{
    private const MAX_OFFSET = 10000000;

    public function __construct(private readonly CategoryTree $tree)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/categories/tree', methods: ['GET'], name: 'categories.tree', acl: 'category:read', query: ['blog', 'offset', 'parent'])]
    public function tree(Request $request, AdminApiContext $context): array
    {
        return $this->tree->level(
            QueryValue::int($request, 'parent', 1, 1, 4294967295),
            QueryValue::int($request, 'offset', 0, 0, self::MAX_OFFSET),
            QueryValue::flag($request, 'blog')
        ) ?? throw ProblemException::notFound('Unknown category.');
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/categories/search', methods: ['GET'], name: 'categories.search', acl: 'category:read', query: ['blog', 'ids', 'q'])]
    public function search(Request $request, AdminApiContext $context): array
    {
        $blog = QueryValue::flag($request, 'blog');
        $ids = QueryValue::ids($request, 'ids', CategoryTree::MAX_IDS);
        $search = QueryValue::text($request, 'q', 100);
        if (($ids === null) === ($search === null)) {
            throw ProblemException::badRequest('Send either "q" (1 to 100 characters) or "ids[]".');
        }

        return ['items' => $ids !== null ? $this->tree->byIds($ids, $blog) : $this->tree->search((string) $search, $blog)];
    }
}
