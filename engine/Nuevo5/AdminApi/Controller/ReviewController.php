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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Review\ReviewStore;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reviews of articles: approve, answer and delete (docs/backend/reviews.md). Privileges of the resource "vote" as in the
 * Ext JS backend.
 */
final class ReviewController
{
    public const MAX_IDS = 100;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly Connection $connection, private readonly ReviewStore $reviews)
    {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'v.id', ListColumn::TYPE_INTEGER),
            new ListColumn('date', 'v.datum', ListColumn::TYPE_DATETIME, slowSort: true),
            new ListColumn('active', '(v.active = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('points', 'v.points', ListColumn::TYPE_DECIMAL),
            new ListColumn('headline', 'v.headline', searchable: true, slowSort: true),
            new ListColumn('comment', 'v.comment', sortable: false, searchable: true, operators: ['contains']),
            new ListColumn('author', 'v.name', searchable: true, slowSort: true),
            new ListColumn('email', 'v.email', sortable: false, searchable: true),
            new ListColumn('articleId', 'v.articleID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('article', 'a.name', searchable: true, slowSort: true),
            new ListColumn('shopId', 'v.shop_id', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('verified', '(v.verified_purchase = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('answered', "(TRIM(v.answer) <> '')", ListColumn::TYPE_BOOLEAN, slowSort: true),
        ], '-date', 'v.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/reviews/schema', methods: ['GET'], name: 'reviews.schema', acl: 'vote:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/reviews', methods: ['GET'], name: 'reviews.list', acl: 'vote:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('bewertungen', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('v.*', 'a.name AS article', 's.name AS shop')
            ->from('s_articles_vote', 'v')
            ->leftJoin('v', 's_articles', 'a', 'a.id = v.articleID')
            ->leftJoin('v', 's_core_shops', 's', 's.id = v.shop_id');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => ReviewStore::summary($row) + ['comment' => (string) $row['comment']], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/reviews/{id}', methods: ['GET'], name: 'reviews.detail', acl: 'vote:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->reviews->detail((int) $request->attributes->get('id'), $context);
    }

    /**
     * Saves "answer" and "shopId"; everything else belongs to the customer and is refused (422, "unknown").
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/reviews/{id}', methods: ['PUT'], name: 'reviews.update', acl: 'vote:comment', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->reviews->update($id, JsonBody::decode($request));

        return $this->reviews->detail($id, $context);
    }

    /**
     * Shows ("approved": true) or hides reviews in the shop.
     *
     * @return array{changed: list<int>, notFound: list<int>}
     */
    #[AdminRoute(path: '/reviews/approve', methods: ['POST'], name: 'reviews.approve', acl: 'vote:accept')]
    public function approve(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        if (!\is_bool($body['approved'] ?? null)) {
            throw ProblemException::badRequest('"approved" must be true or false.');
        }

        return $this->reviews->approve(JsonBody::ids($body, self::MAX_IDS), $body['approved']);
    }

    #[AdminRoute(path: '/reviews/{id}', methods: ['DELETE'], name: 'reviews.delete', acl: 'vote:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if ($this->reviews->delete([(int) $request->attributes->get('id')])['deleted'] === []) {
            throw ReviewStore::unknown();
        }

        return ResponseFactory::noContent();
    }

    /**
     * @return array{deleted: list<int>, notFound: list<int>}
     */
    #[AdminRoute(path: '/reviews/delete', methods: ['POST'], name: 'reviews.delete_many', acl: 'vote:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        return $this->reviews->delete(JsonBody::ids(JsonBody::decode($request), self::MAX_IDS));
    }
}
