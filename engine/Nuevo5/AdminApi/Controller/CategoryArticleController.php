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
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Category\CategoryAssignments;
use Nuevo5\AdminApi\Category\CategoryDetails;
use Nuevo5\AdminApi\Category\CategoryManualSorting;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Articles of a category (docs/backend/category-articles.md): assigning, removing and sorting by hand.
 *
 * Privileges of the resource "category": "read" and "update".
 */
final class CategoryArticleController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const LIST_QUERY = ['after', 'filter', 'limit', 'page', 'q', 'sort'];

    public function __construct(
        private readonly Connection $connection,
        private readonly CategoryDetails $details,
        private readonly CategoryAssignments $assignments,
        private readonly CategoryManualSorting $manualSorting,
        private readonly EntityTypeRegistry $entities,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'a.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'a.name', searchable: true),
            new ListColumn('number', 'd.ordernumber', searchable: true),
            new ListColumn('supplier', 's.name', searchable: true),
            new ListColumn('supplierId', 'a.supplierID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('active', 'a.active', ListColumn::TYPE_BOOLEAN),
        ], 'name', 'a.id');
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/categories/{id}/articles/schema', methods: ['GET'], name: 'categories.articles.schema', acl: 'category:read', requirements: self::ID)]
    public function schema(): array
    {
        return self::definition()->describe();
    }

    /**
     * Articles assigned to the category itself, not those of its subcategories.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/categories/{id}/articles', methods: ['GET'], name: 'categories.articles', acl: 'category:read', requirements: self::ID, query: self::LIST_QUERY)]
    #[ListExport('kategorie-artikel', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        return $this->articles($request, fn (QueryBuilder $builder, int $id): QueryBuilder => $builder->innerJoin('a', 's_articles_categories', 'ac', 'ac.articleID = a.id AND ac.categoryID = ' . $id));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/categories/{id}/available-articles/schema', methods: ['GET'], name: 'categories.available_articles.schema', acl: 'category:read', requirements: self::ID)]
    public function availableSchema(): array
    {
        return self::definition()->describe();
    }

    /**
     * Articles that are not assigned to the category itself.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/categories/{id}/available-articles', methods: ['GET'], name: 'categories.available_articles', acl: 'category:read', requirements: self::ID, query: self::LIST_QUERY)]
    #[ListExport('kategorie-weitere-artikel', personalData: false)]
    public function available(Request $request, AdminApiContext $context): array
    {
        return $this->articles($request, static fn (QueryBuilder $builder, int $id): QueryBuilder => $builder->where('NOT EXISTS (SELECT 1 FROM s_articles_categories ac WHERE ac.articleID = a.id AND ac.categoryID = ' . $id . ')'));
    }

    /**
     * Assigns articles ("articleIds", at most 100). 409 with code "has_subcategories", "stream" or "blog" if the
     * category does not show assigned articles.
     *
     * @return array{count: int}
     */
    #[AdminRoute(path: '/categories/{id}/articles', methods: ['POST'], name: 'categories.articles.add', acl: 'category:update', requirements: self::ID)]
    public function add(Request $request, AdminApiContext $context): array
    {
        return ['count' => $this->assignments->add(self::id($request), self::articleIds($request, CategoryAssignments::MAX_ARTICLES))];
    }

    /**
     * Removes articles ("articleIds", at most 100) from the category; the articles themselves stay.
     *
     * @return array{count: int}
     */
    #[AdminRoute(path: '/categories/{id}/articles/remove', methods: ['POST'], name: 'categories.articles.remove', acl: 'category:update', requirements: self::ID)]
    public function remove(Request $request, AdminApiContext $context): array
    {
        return ['count' => $this->assignments->remove(self::id($request), self::articleIds($request, CategoryAssignments::MAX_ARTICLES))];
    }

    /**
     * Active articles shown in the category in their order: those with a position set by hand first, the others by
     * the sorting "sortingId" (default: the first one of the category).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/categories/{id}/manual-sorting', methods: ['GET'], name: 'categories.manual_sorting', acl: 'category:read', requirements: self::ID, query: ['limit', 'page', 'sortingId'])]
    public function order(Request $request, AdminApiContext $context): array
    {
        $sortingId = QueryValue::int($request, 'sortingId', 0, 1, 2147483647);

        return $this->manualSorting->read(self::id($request), QueryValue::int($request, 'page', 1, 1, 100000), QueryValue::int($request, 'limit', 25, 1, 100), $sortingId > 0 ? $sortingId : null);
    }

    /**
     * Sets positions ("positions": [{articleId, position}], at most 100). As in the category module, the articles
     * before the last position get a fixed place as well, in the order of "sortingId".
     */
    #[AdminRoute(path: '/categories/{id}/manual-sorting', methods: ['PUT'], name: 'categories.manual_sorting.assign', acl: 'category:update', requirements: self::ID)]
    public function assign(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $errors = self::unknown($body, ['sortingId', 'positions']);
        $sortingId = $body['sortingId'] ?? null;
        if (!\is_int($sortingId)) {
            $errors[] = ['field' => 'sortingId', 'code' => $sortingId === null ? 'required' : 'type'];
        }
        ['positions' => $positions, 'code' => $code] = CategoryManualSorting::check($body['positions'] ?? null);
        if ($code !== null) {
            $errors[] = ['field' => 'positions', 'code' => $code];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $this->manualSorting->assign(self::id($request), (int) $sortingId, $positions);

        return ResponseFactory::noContent();
    }

    /**
     * Takes away the positions of articles ("articleIds", at most 100).
     *
     * @return array{count: int}
     */
    #[AdminRoute(path: '/categories/{id}/manual-sorting/release', methods: ['POST'], name: 'categories.manual_sorting.release', acl: 'category:update', requirements: self::ID)]
    public function release(Request $request, AdminApiContext $context): array
    {
        return ['count' => $this->manualSorting->release(self::id($request), self::articleIds($request, CategoryManualSorting::MAX_ARTICLES))];
    }

    /**
     * Takes away all positions of the category.
     *
     * @return array{count: int}
     */
    #[AdminRoute(path: '/categories/{id}/manual-sorting', methods: ['DELETE'], name: 'categories.manual_sorting.reset', acl: 'category:update', requirements: self::ID)]
    public function reset(Request $request, AdminApiContext $context): array
    {
        return ['count' => $this->manualSorting->reset(self::id($request))];
    }

    /**
     * @param callable(QueryBuilder, int): QueryBuilder $restrict
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    private function articles(Request $request, callable $restrict): array
    {
        $id = self::id($request);
        if ($this->details->row($id) === null) {
            throw ProblemException::notFound('Unknown category.');
        }
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $restrict(
            $this->connection->createQueryBuilder()
                ->select('a.id', 'a.name', 'a.active', 'a.supplierID', 'd.ordernumber', 's.name AS supplier')
                ->from('s_articles', 'a')
                ->leftJoin('a', 's_articles_details', 'd', 'd.id = a.main_detail_id')
                ->leftJoin('a', 's_articles_supplier', 's', 's.id = a.supplierID'),
            $id
        );
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $images = [];
        foreach ($this->entities->get('article')?->resolve(array_map(static fn (array $row): int => (int) $row['id'], $rows), 'id') ?? [] as $article) {
            $images[$article->id] = $article->image;
        }

        return ListDefinition::result(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'number' => (string) $row['ordernumber'],
            'supplier' => $row['supplier'] !== null ? (string) $row['supplier'] : null,
            'supplierId' => (int) $row['supplierID'] ?: null,
            'active' => (int) $row['active'] === 1,
            'image' => $images[(int) $row['id']] ?? null,
        ], $rows), $total, $query, $rows);
    }

    /**
     * @return list<int>
     */
    private static function articleIds(Request $request, int $max): array
    {
        $body = JsonBody::decode($request);
        $errors = self::unknown($body, ['articleIds']);
        $ids = $body['articleIds'] ?? null;
        $code = match (true) {
            $ids === null || $ids === [] => 'required',
            !\is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== [] => 'type',
            \count($ids) > $max => 'too_many',
            default => null,
        };
        if ($code !== null) {
            $errors[] = ['field' => 'articleIds', 'code' => $code];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $known
     *
     * @return list<array{field: string, code: string}>
     */
    private static function unknown(array $body, array $known): array
    {
        return array_map(static fn (int|string $name): array => ['field' => (string) $name, 'code' => 'unknown'], array_values(array_diff(array_keys($body), $known)));
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }
}
