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
use Nuevo5\AdminApi\Blog\BlogReader;
use Nuevo5\AdminApi\Blog\BlogWriter;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blog articles: list and form (docs/backend/blog.md). Privileges of the resource "blog".
 */
final class BlogArticleController
{
    public const MAX_IDS = 100;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly BlogReader $articles, private readonly BlogWriter $writer)
    {
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/blog/articles/schema', methods: ['GET'], name: 'blog.articles.schema', acl: 'blog:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return BlogReader::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/blog/articles', methods: ['GET'], name: 'blog.articles.list', acl: 'blog:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('blogartikel', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = BlogReader::definition();
        $query = $definition->parse($request);

        return $this->articles->list($query);
    }

    /**
     * @return array{categories: list<array{id: int, parentId: int, name: string, path: string, active: bool, blog: bool}>, authors: list<array{id: int, name: string}>, templates: list<array{id: string, name: string}>, metaDescriptionLength: int}
     */
    #[AdminRoute(path: '/blog/form-options', methods: ['GET'], name: 'blog.form_options', acl: 'blog:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        return $this->articles->formOptions();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/blog/articles/{id}', methods: ['GET'], name: 'blog.articles.detail', acl: 'blog:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->articles->detail((int) $request->attributes->get('id'), $request, $context);
    }

    #[AdminRoute(path: '/blog/articles', methods: ['POST'], name: 'blog.articles.create', acl: 'blog:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->writer->create(JsonBody::decode($request), $context);

        return ResponseFactory::json($this->articles->detail($id, $request, $context), 201);
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read; 409 if someone else saved in the meantime,
     * unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/blog/articles/{id}', methods: ['PUT'], name: 'blog.articles.update', acl: 'blog:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->update($id, JsonBody::decode($request), $context);

        return $this->articles->detail($id, $request, $context);
    }

    #[AdminRoute(path: '/blog/articles/{id}/duplicate', methods: ['POST'], name: 'blog.articles.duplicate', acl: 'blog:create', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        if (array_diff(array_keys($body), ['title']) !== [] || !\is_string($body['title'] ?? null)) {
            throw ProblemException::badRequest('Send the title of the copy as "title" and nothing else.');
        }
        $id = $this->writer->duplicate((int) $request->attributes->get('id'), $body['title']);

        return ResponseFactory::json($this->articles->detail($id, $request, $context), 201);
    }

    /**
     * 409 with the texts and settings that link to the article, unless "force" is set.
     */
    #[AdminRoute(path: '/blog/articles/{id}', methods: ['DELETE'], name: 'blog.articles.delete', acl: 'blog:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if (!$this->writer->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context)) {
            throw ProblemException::notFound('Unknown blog article.');
        }

        return ResponseFactory::noContent();
    }

    /**
     * @return array{deleted: list<int>, notFound: list<int>, inUse: list<array{id: int, name: string, forceable: bool}>}
     */
    #[AdminRoute(path: '/blog/articles/delete', methods: ['POST'], name: 'blog.articles.delete_many', acl: 'blog:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }

        return $this->writer->deleteMany(self::ids($body), $force, $context);
    }

    /**
     * "ids" of a request for several records.
     *
     * @param array<string, mixed> $body
     *
     * @return list<int>
     */
    public static function ids(array $body): array
    {
        $ids = $body['ids'] ?? null;
        if (!\is_array($ids) || !array_is_list($ids) || $ids === [] || \count($ids) > self::MAX_IDS || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            throw ProblemException::badRequest(\sprintf('"ids" must be a list of 1 to %d ids.', self::MAX_IDS));
        }

        return array_values(array_unique($ids));
    }
}
