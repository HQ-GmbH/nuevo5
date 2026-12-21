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

namespace Nuevo5\AdminApi\Category;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ArticleCategoryInput;

/**
 * Category tree for selection: one level at a time, search by name and categories by id with their parents. Used by
 * the routes of the article page (right "article:read") and by /v1/categories (right "category:read").
 */
final class CategoryTree
{
    /**
     * Categories per level of the tree in one answer; the rest follows with "offset".
     */
    public const TREE_LIMIT = 200;

    public const SEARCH_LIMIT = 50;

    public const MAX_IDS = 100;

    /**
     * Blog categories and the categories above them, so that the tree can be opened down to them.
     */
    private const BLOG_BRANCH = "(%1\$s.blog = 1 OR EXISTS (SELECT 1 FROM s_categories b WHERE b.blog = 1 AND b.path LIKE CONCAT('%%|', %1\$s.id, '|%%')))";

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Children of a category in the order of the category module; null if the category does not exist.
     *
     * @param bool|null $blog true: blog categories and their parents, false: no blog categories, null: all
     *
     * @return array{parent: int, items: list<array{id: int, name: string, active: bool, blog: bool, childCount: int}>, total: int, offset: int, limit: int}|null
     */
    public function level(int $parent, int $offset, ?bool $blog = null): ?array
    {
        if ($this->connection->fetchOne('SELECT 1 FROM s_categories WHERE id = ?', [$parent]) === false) {
            return null;
        }
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_categories c WHERE c.parent = ?' . self::branch('c', $blog), [$parent]);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT c.id, c.description, c.active, c.blog, ' . self::childCount($blog) . ' AS child_count
             FROM s_categories c
             WHERE c.parent = ?' . self::branch('c', $blog) . '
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
     * Categories found by name (at most SEARCH_LIMIT) with their parents.
     *
     * @return list<array{id: int, name: string, path: list<string>, pathIds: list<int>, active: bool, blog: bool, childCount: int}>
     */
    public function search(string $search, ?bool $blog = null): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT c.id, c.description, c.path, c.active, c.blog, ' . self::childCount($blog) . ' AS child_count
             FROM s_categories c
             WHERE c.parent IS NOT NULL AND c.description LIKE ?' . ($blog !== null ? ' AND c.blog = ' . (int) $blog : '') . '
             ORDER BY c.description, c.id
             LIMIT ' . self::SEARCH_LIMIT,
            ['%' . addcslashes(trim($search), '%_\\') . '%']
        );

        return $this->presentAll($rows);
    }

    /**
     * Categories by id with their parents, in the order of the ids; unknown ids are left out.
     *
     * @param list<int> $ids
     *
     * @return list<array{id: int, name: string, path: list<string>, pathIds: list<int>, active: bool, blog: bool, childCount: int}>
     */
    public function byIds(array $ids, ?bool $blog = null): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT c.id, c.description, c.path, c.active, c.blog, ' . self::childCount($blog) . ' AS child_count
             FROM s_categories c
             WHERE c.parent IS NOT NULL AND c.id IN (?)' . ($blog !== null ? ' AND c.blog = ' . (int) $blog : ''),
            [$ids],
            [ArrayParameterType::INTEGER]
        );
        $order = array_flip($ids);
        usort($rows, static fn (array $a, array $b): int => $order[(int) $a['id']] <=> $order[(int) $b['id']]);

        return $this->presentAll($rows);
    }

    /**
     * Adds the parents (ids, root first, and names) to category rows, with one query for all names.
     *
     * @param list<array<string, mixed>> $rows rows with id and path
     *
     * @return list<array<string, mixed>>
     */
    public function withNames(array $rows): array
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
            $rows[$index]['parent_names'] = array_map(static fn (int $parentId): string => $names[$parentId] ?? '', $ids);
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row row of withNames()
     *
     * @return array{id: int, name: string, path: list<string>, pathIds: list<int>, active: bool, blog: bool}
     */
    public static function present(array $row): array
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

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array{id: int, name: string, path: list<string>, pathIds: list<int>, active: bool, blog: bool, childCount: int}>
     */
    private function presentAll(array $rows): array
    {
        return array_map(
            static fn (array $row): array => self::present($row) + ['childCount' => (int) $row['child_count']],
            $this->withNames($rows)
        );
    }

    private static function childCount(?bool $blog): string
    {
        return '(SELECT COUNT(*) FROM s_categories child WHERE child.parent = c.id' . self::branch('child', $blog) . ')';
    }

    private static function branch(string $alias, ?bool $blog): string
    {
        return match ($blog) {
            null => '',
            true => ' AND ' . sprintf(self::BLOG_BRANCH, $alias),
            false => sprintf(' AND %s.blog = 0', $alias),
        };
    }
}
