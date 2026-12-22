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
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Blog\BlogComments;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Comments on blog articles (docs/backend/blog.md). They contain names and mail addresses of visitors, so reading them
 * needs the privilege "comments" too.
 */
final class BlogCommentController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly BlogComments $comments)
    {
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/blog/comments/schema', methods: ['GET'], name: 'blog.comments.schema', acl: 'blog:comments')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return BlogComments::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/blog/comments', methods: ['GET'], name: 'blog.comments.list', acl: 'blog:comments', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('blogkommentare', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = BlogComments::definition();
        $query = $definition->parse($request);

        return $this->comments->list($query);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/blog/comments/{id}', methods: ['GET'], name: 'blog.comments.detail', acl: 'blog:comments', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->comments->detail((int) $request->attributes->get('id'));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/blog/comments/{id}', methods: ['PUT'], name: 'blog.comments.update', acl: 'blog:comments', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->comments->update($id, JsonBody::decode($request));

        return $this->comments->detail($id);
    }

    /**
     * @return array{updated: list<int>}
     */
    #[AdminRoute(path: '/blog/comments/status', methods: ['POST'], name: 'blog.comments.status', acl: 'blog:comments')]
    public function status(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        if (!\is_bool($body['active'] ?? null)) {
            throw ProblemException::badRequest('"active" must be true or false.');
        }

        return ['updated' => $this->comments->setActive(BlogArticleController::ids($body), $body['active'])];
    }

    /**
     * @return array{deleted: list<int>}
     */
    #[AdminRoute(path: '/blog/comments/delete', methods: ['POST'], name: 'blog.comments.delete', acl: 'blog:comments')]
    public function delete(Request $request, AdminApiContext $context): array
    {
        return ['deleted' => $this->comments->delete(BlogArticleController::ids(JsonBody::decode($request)))];
    }
}
