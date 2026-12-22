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
use Doctrine\DBAL\ParameterType;

/**
 * Paths of the categories (s_categories.path: "|parent|parent of the parent|…|") and the articles shown in them
 * (s_articles_categories_ro: one row per article, assigned category and category above it).
 *
 * The result is that of the core (CategoryDenormalization), but written per category with a few statements instead of
 * several per article: for one category at a time the articles are exchanged in one transaction, so a listing is
 * never empty while a large branch is moved. Every method can be repeated without harm.
 */
class CategoryPaths
{
    /**
     * Length of the column s_categories.path
     */
    public const MAX_PATH = 255;

    private const MAX_DEPTH = 200;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The category and all categories below it, read from the parents and not from the paths.
     *
     * @return list<int> sorted; empty if the category does not exist
     */
    public function subtree(int $id): array
    {
        $level = $this->connection->fetchFirstColumn('SELECT id FROM s_categories WHERE id = ?', [$id]);
        $found = [];
        while ($level !== []) {
            foreach ($level as $category) {
                $found[(int) $category] = true;
            }
            $level = array_filter(
                $this->connection->fetchFirstColumn('SELECT id FROM s_categories WHERE parent IN (?)', [$level], [ArrayParameterType::INTEGER]),
                static fn (mixed $category): bool => !isset($found[(int) $category])
            );
        }
        $ids = array_keys($found);
        sort($ids);

        return $ids;
    }

    /**
     * Categories above a category, nearest first, without the root.
     *
     * @return list<int>
     */
    public function ancestors(int $id): array
    {
        $ancestors = [];
        $parent = (int) $this->connection->fetchOne('SELECT parent FROM s_categories WHERE id = ?', [$id]);
        while ($parent > 0 && $parent !== $id && !\in_array($parent, $ancestors, true) && \count($ancestors) < self::MAX_DEPTH) {
            $next = $this->connection->fetchOne('SELECT parent FROM s_categories WHERE id = ? AND parent IS NOT NULL', [$parent]);
            if ($next === false) {
                break;
            }
            $ancestors[] = $parent;
            $parent = (int) $next;
        }

        return $ancestors;
    }

    /**
     * @param list<int> $ancestors nearest first
     */
    public static function path(array $ancestors): string
    {
        return $ancestors !== [] ? '|' . implode('|', $ancestors) . '|' : '';
    }

    /**
     * Whether the paths of the category and of everything below it still fit into the column if its path is $path.
     */
    public function fits(int $id, string $path): bool
    {
        $needle = '|' . $id . '|';
        $below = $this->connection->fetchOne(
            'SELECT MAX(LOCATE(?, path)) FROM s_categories WHERE path LIKE ?',
            [$needle, '%' . $needle . '%']
        );
        $length = \strlen($path);

        return $length <= self::MAX_PATH
            && ($below === null || $below === false || (int) $below - 1 + \strlen($needle) + max(0, $length - 1) <= self::MAX_PATH);
    }

    /**
     * Paths of all categories below a category whose own path has become $path.
     */
    public function moveBelow(int $id, string $path): void
    {
        $needle = '|' . $id . '|';
        $this->connection->executeStatement(
            'UPDATE s_categories SET path = CONCAT(LEFT(path, LOCATE(?, path) + ?), ?) WHERE path LIKE ?',
            [$needle, \strlen($needle) - 1, substr($path, 1), '%' . $needle . '%']
        );
    }

    /**
     * Assignments of articles to the given categories.
     *
     * @param list<int> $ids
     */
    public function assignmentCount(array $ids): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_categories WHERE categoryID IN (?)', [$ids], [ArrayParameterType::INTEGER]);
    }

    /**
     * Sets the path of a category according to its parents.
     *
     * @return list<int> categories above, nearest first
     */
    public function repairPath(int $id): array
    {
        $ancestors = $this->ancestors($id);
        $path = self::path($ancestors);
        // A path that does not fit would be cut off: the length is checked before moving, so keep the old one
        if (\strlen($path) <= self::MAX_PATH) {
            $this->connection->executeStatement(
                "UPDATE s_categories SET path = ? WHERE id = ? AND parent IS NOT NULL AND COALESCE(path, '') <> ?",
                [$path !== '' ? $path : null, $id, $path]
            );
        }

        return $ancestors;
    }

    /**
     * Sets the path of a category and the articles shown in it and above it according to its parents.
     */
    public function repair(int $id): void
    {
        $this->connection->transactional(function () use ($id): void {
            $chain = [$id, ...$this->repairPath($id)];
            // Shown above categories that no longer are above this one
            $this->connection->executeStatement(
                'DELETE shown FROM s_articles_categories assigned
                 JOIN s_articles_categories_ro shown ON shown.articleID = assigned.articleID AND shown.parentCategoryID = assigned.categoryID
                 WHERE assigned.categoryID = ? AND shown.categoryID NOT IN (?)',
                [$id, $chain],
                [ParameterType::INTEGER, ArrayParameterType::INTEGER]
            );
            // Articles no longer assigned
            $this->connection->executeStatement(
                'DELETE shown FROM s_articles_categories_ro own
                 JOIN s_articles_categories_ro shown ON shown.articleID = own.articleID AND shown.parentCategoryID = own.parentCategoryID
                 LEFT JOIN s_articles_categories assigned ON assigned.articleID = own.articleID AND assigned.categoryID = own.parentCategoryID
                 WHERE own.categoryID = ? AND own.parentCategoryID = ? AND assigned.id IS NULL',
                [$id, $id]
            );
            $this->connection->executeStatement(
                'INSERT IGNORE INTO s_articles_categories_ro (articleID, categoryID, parentCategoryID)
                 SELECT assigned.articleID, c.id, assigned.categoryID
                 FROM s_articles_categories assigned
                 JOIN s_categories c ON c.id IN (?) AND c.parent IS NOT NULL
                 WHERE assigned.categoryID = ?',
                [$chain, $id],
                [ArrayParameterType::INTEGER, ParameterType::INTEGER]
            );
        });
    }
}
