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

namespace Nuevo5\AdminApi\Maintenance;

use Doctrine\DBAL\Connection;

/**
 * What the repair of the categories would find and delete. Changes nothing.
 *
 * - An assignment (s_articles_categories) without its article or category is left over and has no effect: deleted.
 * - The index of the shown articles (s_articles_categories_ro) is computed from the assignments: rebuilt.
 * - Categories without a parent are only reported; nobody but the shop owner knows where they belong.
 */
class CategoryCheck
{
    public const EXAMPLES = 20;

    private const ORPHANS = 'FROM s_articles_categories ac
        LEFT JOIN s_articles a ON a.id = ac.articleID
        LEFT JOIN s_categories c ON c.id = ac.categoryID
        WHERE (a.id IS NULL OR c.id IS NULL)';

    private const SUPERFLUOUS = 'FROM s_articles_categories_ro ro
        LEFT JOIN s_articles_categories ac ON ac.articleID = ro.articleID AND ac.categoryID = ro.parentCategoryID
        LEFT JOIN s_categories c ON c.id = ro.categoryID
        WHERE (ac.id IS NULL OR c.id IS NULL)';

    private const WITHOUT_PARENT = 'FROM s_categories c LEFT JOIN s_categories p ON p.id = c.parent WHERE c.parent IS NOT NULL AND p.id IS NULL';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{categories: int, assignments: int, orphans: array{total: int, articleMissing: int, categoryMissing: int, examples: list<array{articleId: int, article: string|null, categoryId: int, category: string|null}>}, index: array{missing: int, superfluous: int}, withoutParent: array{total: int, examples: list<array{id: int, name: string}>}}
     */
    public function report(): array
    {
        $orphans = $this->connection->fetchAssociative('SELECT COUNT(*) AS total, COALESCE(SUM(a.id IS NULL), 0) AS articles ' . self::ORPHANS) ?: ['total' => 0, 'articles' => 0];

        return [
            'categories' => $this->count('SELECT COUNT(*) FROM s_categories WHERE parent IS NOT NULL'),
            'assignments' => $this->count('SELECT COUNT(*) FROM s_articles_categories'),
            'orphans' => [
                'total' => (int) $orphans['total'],
                'articleMissing' => (int) $orphans['articles'],
                'categoryMissing' => (int) $orphans['total'] - (int) $orphans['articles'],
                'examples' => array_map(static fn (array $row): array => [
                    'articleId' => (int) $row['articleID'],
                    'article' => $row['article'] !== null ? (string) $row['article'] : null,
                    'categoryId' => (int) $row['categoryID'],
                    'category' => $row['category'] !== null ? (string) $row['category'] : null,
                ], $this->connection->fetchAllAssociative(
                    'SELECT ac.articleID, a.name AS article, ac.categoryID, c.description AS category ' . self::ORPHANS . ' ORDER BY ac.id LIMIT ' . self::EXAMPLES
                )),
            ],
            'index' => [
                'missing' => $this->count(
                    'SELECT COUNT(*) FROM s_articles_categories ac
                       JOIN s_articles a ON a.id = ac.articleID
                       JOIN s_categories c ON c.id = ac.categoryID AND c.parent IS NOT NULL
                       LEFT JOIN s_articles_categories_ro ro ON ro.articleID = ac.articleID AND ro.categoryID = ac.categoryID AND ro.parentCategoryID = ac.categoryID
                      WHERE ro.id IS NULL'
                ),
                'superfluous' => $this->superfluous(),
            ],
            'withoutParent' => [
                'total' => $this->count('SELECT COUNT(*) ' . self::WITHOUT_PARENT),
                'examples' => array_map(
                    static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['description']],
                    $this->connection->fetchAllAssociative('SELECT c.id, c.description ' . self::WITHOUT_PARENT . ' ORDER BY c.id LIMIT ' . self::EXAMPLES)
                ),
            ],
        ];
    }

    /**
     * Left over assignments up to the given id, all without one.
     */
    public function orphans(?int $maxId = null): int
    {
        return $this->count('SELECT COUNT(*) ' . self::ORPHANS . ($maxId !== null ? ' AND ac.id <= ' . $maxId : ''));
    }

    /**
     * @return list<int>
     */
    public function orphanIds(int $maxId, int $limit): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT ac.id ' . self::ORPHANS . ' AND ac.id <= ' . $maxId . ' ORDER BY ac.id LIMIT ' . $limit));
    }

    public function superfluous(): int
    {
        return $this->count('SELECT COUNT(*) ' . self::SUPERFLUOUS);
    }

    /**
     * @return list<int>
     */
    public function superfluousIds(int $limit): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT ro.id ' . self::SUPERFLUOUS . ' LIMIT ' . $limit));
    }

    private function count(string $sql): int
    {
        return (int) $this->connection->fetchOne($sql);
    }
}
