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
use Nuevo5\AdminApi\Blog\ProductBlogAssignments;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Blog articles of a product, for the page of the product (docs/admin-api/blog.md).
 *
 * The assignment is part of the blog article, so the privileges of the blog apply; the product itself does not change
 * and only has to be readable.
 */
final class ProductBlogController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly ProductBlogAssignments $assignments,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/blog-articles', methods: ['GET'], name: 'blog.product', acl: 'blog:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        self::assertProductAllowed($context);

        return $this->assignments->read((int) $request->attributes->get('id'), $context);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/blog-articles', methods: ['PUT'], name: 'blog.product.update', acl: 'blog:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        self::assertProductAllowed($context);
        $id = (int) $request->attributes->get('id');
        $this->assignments->save($id, JsonBody::decode($request));

        return $this->assignments->read($id, $context);
    }

    private static function assertProductAllowed(AdminApiContext $context): void
    {
        if (!$context->isAllowed('article', 'read')) {
            throw ProblemException::forbidden('The privilege "article" / "read" is missing.');
        }
    }
}
