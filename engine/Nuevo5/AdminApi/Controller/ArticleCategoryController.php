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

use Closure;
use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticleCategoryInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Models\Article\Article;
use Shopware\Models\Category\Category;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Categories of an article (step C3c4, docs/BACKEND-ARCHITEKTUR.md), as the tab "Kategorien" of the Ext JS article
 * module: assigned categories, the SEO category per shop, and the category tree to choose from (loaded level by
 * level, with a search by name for large trees).
 *
 * Saving goes through the article resource of the REST API and the Doctrine model of the article: categories that are
 * no longer wanted are removed from the collection of the model, new ones are added by the resource. The core keeps
 * the denormalized table s_articles_categories_ro up to date through its CategorySubscriber (collection changes of
 * the model), as for the Ext JS backend; nothing here writes that table.
 *
 * Privileges as in the Ext JS module: "article" / "read" to read, "save" to change.
 */
final class ArticleCategoryController
{
    /**
     * Categories per level of the tree in one answer; the rest follows with "offset".
     */
    public const TREE_LIMIT = 200;

    public const SEARCH_LIMIT = 50;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * @param Closure(): ArticleResource $articles
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $articles,
    ) {
    }

    /**
     * One level of the category tree: the children of "parent" (default: the root, id 1), in the order of the
     * category module, with the number of their own children so that the tree loads further levels on demand.
     *
     * @return array{parent: int, items: list<array{id: int, name: string, active: bool, blog: bool, childCount: int}>, total: int, offset: int, limit: int}
     */
    #[AdminRoute(path: '/articles/category-tree', methods: ['GET'], name: 'articles.category_tree', acl: 'article:read', query: ['offset', 'parent'])]
    public function tree(Request $request, AdminApiContext $context): array
    {
        $parent = self::queryInt($request, 'parent', 1);
        $offset = self::queryInt($request, 'offset', 0);
        if ($parent < 1 || $offset < 0) {
            throw ProblemException::badRequest('"parent" must be a positive and "offset" a non-negative whole number.');
        }
        if ($this->connection->fetchOne('SELECT 1 FROM s_categories WHERE id = ?', [$parent]) === false) {
            throw ProblemException::notFound('Unknown category.');
        }
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_categories WHERE parent = ?', [$parent]);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT c.id, c.description, c.active, c.blog,
                    (SELECT COUNT(*) FROM s_categories child WHERE child.parent = c.id) AS child_count
             FROM s_categories c
             WHERE c.parent = ?
             ORDER BY c.position, c.description, c.id
             LIMIT ' . self::TREE_LIMIT . ' OFFSET ' . $offset,
            [$parent]
        );

        return [
            'parent' => $parent,
            'items' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['description'],
                'active' => (int) $row['active'] === 1,
                'blog' => (int) $row['blog'] === 1,
                'childCount' => (int) $row['child_count'],
            ], $rows),
            'total' => $total,
            'offset' => $offset,
            'limit' => self::TREE_LIMIT,
        ];
    }

    /**
     * Categories found by name (at most 50), with the names and ids of their parents; for large trees, where
     * opening level by level would take long.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/articles/category-search', methods: ['GET'], name: 'articles.category_search', acl: 'article:read', query: ['q'])]
    public function search(Request $request, AdminApiContext $context): array
    {
        $search = $request->query->get('q');
        if (!\is_string($search) || trim($search) === '' || mb_strlen($search) > 100) {
            throw ProblemException::badRequest('"q" must be text of 1 to 100 characters.');
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT c.id, c.description, c.path, c.active, c.blog,
                    (SELECT COUNT(*) FROM s_categories child WHERE child.parent = c.id) AS child_count
             FROM s_categories c
             WHERE c.parent IS NOT NULL AND c.description LIKE ?
             ORDER BY c.description, c.id
             LIMIT ' . self::SEARCH_LIMIT,
            ['%' . addcslashes(trim($search), '%_\\') . '%']
        );

        return ['items' => array_map(fn (array $row): array => $this->present($row) + ['childCount' => (int) $row['child_count']], $this->withNames($rows))];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/categories', methods: ['GET'], name: 'articles.categories', acl: 'article:read', requirements: self::ID)]
    public function read(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Replaces the assigned categories and the SEO categories of an article. "categories" lists the ids of all
     * categories the article should be in; "seoCategories" one entry per shop, the category must be assigned and lie
     * in the category tree of the shop. "changed" as for PUT /v1/articles/{id}.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/categories', methods: ['PUT'], name: 'articles.categories.update', acl: 'article:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = ArticleChangeGuard::check($this->connection, $id, JsonBody::decode($request));
        foreach (array_keys($body) as $name) {
            if ($name !== 'categories' && $name !== 'seoCategories') {
                throw ProblemException::invalidFields([['field' => (string) $name, 'code' => 'unknown']]);
            }
        }
        $checked = ArticleCategoryInput::check($body['categories'] ?? null, $body['seoCategories'] ?? []);
        $errors = $checked['errors'];
        $wanted = $checked['categories'];

        $rows = $wanted === [] ? [] : $this->connection->fetchAllAssociativeIndexed(
            'SELECT id, path FROM s_categories WHERE id IN (?) AND parent IS NOT NULL',
            [$wanted],
            [ArrayParameterType::INTEGER]
        );
        foreach ($wanted as $index => $categoryId) {
            if (!isset($rows[$categoryId])) {
                $errors[] = ['field' => 'categories.' . $index, 'code' => 'unknown'];
            }
        }
        $shops = $this->shops();
        foreach ($checked['seoCategories'] as $index => $seo) {
            $shop = $shops[$seo['shopId']] ?? null;
            if ($shop === null) {
                $errors[] = ['field' => 'seoCategories.' . $index . '.shopId', 'code' => 'unknown'];
                continue;
            }
            $category = $rows[$seo['categoryId']] ?? null;
            if ($category !== null && !ArticleCategoryInput::inShopTree($seo['categoryId'], ArticleCategoryInput::parentIds((string) $category['path']), $shop['categoryId'])) {
                $errors[] = ['field' => 'seoCategories.' . $index . '.categoryId', 'code' => 'not_in_shop'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $resource = ($this->articles)();
        $manager = $resource->getManager();
        $this->connection->beginTransaction();
        try {
            $article = $manager->find(Article::class, $id);
            if (!$article instanceof Article) {
                throw ProblemException::notFound('Unknown article.');
            }
            // Removed through the collection of the model, so that the CategorySubscriber of the core updates
            // s_articles_categories_ro; the resource only adds (replace = false)
            $assigned = [];
            foreach ($article->getCategories()->toArray() as $category) {
                if (!$category instanceof Category) {
                    continue;
                }
                if (\in_array((int) $category->getId(), $wanted, true)) {
                    $assigned[] = (int) $category->getId();
                } else {
                    $article->getCategories()->removeElement($category);
                }
            }
            $resource->update($id, [
                'categories' => array_values(array_map(static fn (int $categoryId): array => ['id' => $categoryId], array_diff($wanted, $assigned))),
                '__options_categories' => ['replace' => false],
                'seoCategories' => array_values($checked['seoCategories']),
                'changed' => new DateTime(),
            ]);
            $this->connection->commit();
        } catch (NotFoundException) {
            $this->connection->rollBack();
            $manager->clear();
            throw ProblemException::notFound('Unknown article.');
        } catch (ValidationException|CustomValidationException $exception) {
            $this->connection->rollBack();
            $manager->clear();
            throw new ProblemException(422, 'Unprocessable Content', 'The categories cannot be saved: ' . $exception->getMessage());
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $manager->clear();
            throw $exception;
        }
        $manager->clear();

        return $this->load($id, $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $changed = $this->connection->fetchOne('SELECT changetime FROM s_articles WHERE id = ?', [$id]);
        if ($changed === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT c.id, c.description, c.path, c.active, c.blog
             FROM s_articles_categories ac
             INNER JOIN s_categories c ON c.id = ac.categoryID
             WHERE ac.articleID = ?
             ORDER BY c.description, c.id',
            [$id]
        );
        $seo = array_map(static fn (array $row): array => ['shopId' => (int) $row['shop_id'], 'categoryId' => (int) $row['category_id']], $this->connection->fetchAllAssociative(
            'SELECT shop_id, category_id FROM s_articles_categories_seo WHERE article_id = ? ORDER BY shop_id',
            [$id]
        ));

        return [
            'articleId' => $id,
            'changed' => ArticleChangeGuard::dateTime($changed),
            'categories' => array_map($this->present(...), $this->withNames($rows)),
            'seoCategories' => $seo,
            'shops' => array_values($this->shops()),
            'canSave' => $context->isAllowed('article', 'save'),
        ];
    }

    /**
     * Shops in the order of the shop settings, main shops before their language shops; "categoryId" is the main
     * category of the shop (language shops without one use the category of their main shop).
     *
     * @return array<int, array{id: int, name: string, mainId: int|null, categoryId: int|null}>
     */
    private function shops(): array
    {
        $shops = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, s.main_id, COALESCE(s.category_id, m.category_id) AS category_id
             FROM s_core_shops s
             LEFT JOIN s_core_shops m ON m.id = s.main_id
             ORDER BY COALESCE(s.main_id, s.id), s.main_id IS NOT NULL, s.position, s.id'
        ) as $row) {
            $shops[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'mainId' => $row['main_id'] !== null ? (int) $row['main_id'] : null,
                'categoryId' => $row['category_id'] !== null ? (int) $row['category_id'] : null,
            ];
        }

        return $shops;
    }

    /**
     * Adds the parents (ids, root first, and names) to category rows, with one query for all names.
     *
     * @param list<array<string, mixed>> $rows rows with id and path
     *
     * @return list<array<string, mixed>>
     */
    private function withNames(array $rows): array
    {
        $parentIds = [];
        foreach ($rows as $index => $row) {
            $rows[$index]['parent_ids'] = ArticleCategoryInput::parentIds((string) $row['path']);
            array_push($parentIds, ...$rows[$index]['parent_ids']);
        }
        $parentIds = array_values(array_unique($parentIds));
        $names = [];
        if ($parentIds !== []) {
            foreach ($this->connection->fetchAllKeyValue('SELECT id, description FROM s_categories WHERE id IN (?)', [$parentIds], [ArrayParameterType::INTEGER]) as $key => $name) {
                $names[(int) $key] = (string) $name;
            }
        }
        foreach ($rows as $index => $row) {
            /** @var list<int> $ids */
            $ids = $row['parent_ids'];
            $rows[$index]['parent_names'] = array_values(array_map(static fn (int $parentId): string => $names[$parentId] ?? '', $ids));
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row row of withNames()
     *
     * @return array{id: int, name: string, path: list<string>, pathIds: list<int>, active: bool, blog: bool}
     */
    private function present(array $row): array
    {
        /** @var list<string> $names */
        $names = $row['parent_names'];
        /** @var list<int> $ids */
        $ids = $row['parent_ids'];

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['description'],
            'path' => $names,
            'pathIds' => $ids,
            'active' => (int) $row['active'] === 1,
            'blog' => (int) $row['blog'] === 1,
        ];
    }

    private static function queryInt(Request $request, string $name, int $default): int
    {
        $value = $request->query->get($name);
        if ($value === null) {
            return $default;
        }
        if (!\is_string($value) || preg_match('/^\d{1,10}$/', $value) !== 1) {
            throw ProblemException::badRequest(sprintf('"%s" must be a whole number.', $name));
        }

        return (int) $value;
    }
}
