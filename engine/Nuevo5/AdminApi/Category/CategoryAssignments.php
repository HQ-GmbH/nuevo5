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
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article;
use Shopware\Models\Category\Category;

/**
 * Assigns articles to a category and removes them from it, through the models, so that the listeners of the core and of
 * plugins run as with the category module.
 */
final class CategoryAssignments
{
    /**
     * Articles in one request; the page sends larger selections in parts
     */
    public const MAX_ARTICLES = 100;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly CategoryDetails $details,
        private readonly CategoryPaths $paths,
        private readonly CategoryLock $lock,
        private readonly CategoryProductPages $pages,
    ) {
    }

    /**
     * Articles that are assigned already or no longer exist are left out.
     *
     * @param list<int> $articleIds
     *
     * @return int number of articles assigned
     */
    public function add(int $categoryId, array $articleIds): int
    {
        $added = $this->lock->run(fn (): array => $this->connection->transactional(function () use ($categoryId, $articleIds): array {
            $row = $this->details->row($categoryId, true) ?? throw ProblemException::notFound('Unknown category.');
            $this->assertAssignable($categoryId, $row);

            return $this->change($categoryId, array_values(array_diff($articleIds, $this->assigned($categoryId, $articleIds))), true);
        }));
        $this->renew($categoryId, $added);

        return \count($added);
    }

    /**
     * The articles themselves stay. Positions set by hand go where an article is no longer shown.
     *
     * @param list<int> $articleIds
     *
     * @return int number of articles removed
     */
    public function remove(int $categoryId, array $articleIds): int
    {
        $removed = $this->lock->run(fn (): array => $this->connection->transactional(function () use ($categoryId, $articleIds): array {
            $this->details->row($categoryId, true) ?? throw ProblemException::notFound('Unknown category.');
            $removed = $this->change($categoryId, $this->assigned($categoryId, $articleIds), false);
            if ($removed !== []) {
                $this->connection->executeStatement(
                    'DELETE m FROM s_categories_manual_sorting m
                     LEFT JOIN s_articles_categories_ro shown ON shown.articleID = m.product_id AND shown.categoryID = m.category_id
                     WHERE m.category_id IN (?) AND m.product_id IN (?) AND shown.id IS NULL',
                    [[$categoryId, ...$this->paths->ancestors($categoryId)], $removed],
                    [ArrayParameterType::INTEGER, ArrayParameterType::INTEGER]
                );
            }

            return $removed;
        }));
        $this->renew($categoryId, $removed);

        return \count($removed);
    }

    /**
     * Articles belong to the categories at the end of the tree; a stream and a blog do not show assigned articles.
     *
     * @param array<string, mixed> $row
     */
    private function assertAssignable(int $categoryId, array $row): void
    {
        $code = match (true) {
            (int) $row['blog'] === 1 => 'blog',
            (int) $row['stream_id'] > 0 => 'stream',
            $this->connection->fetchOne('SELECT 1 FROM s_categories WHERE parent = ? LIMIT 1', [$categoryId]) !== false => 'has_subcategories',
            default => null,
        };
        if ($code !== null) {
            throw new ProblemException(409, 'Conflict', 'No articles can be assigned to this category.', extensions: ['code' => $code]);
        }
    }

    /**
     * @param list<int> $articleIds
     *
     * @return list<int>
     */
    private function change(int $categoryId, array $articleIds, bool $add): array
    {
        $category = $this->models->find(Category::class, $categoryId);
        if ($articleIds === [] || !$category instanceof Category) {
            return [];
        }
        $changed = [];
        foreach ($this->models->getRepository(Article::class)->findBy(['id' => $articleIds]) as $article) {
            if ($article instanceof Article) {
                $add ? $article->addCategory($category) : $article->removeCategory($category);
                $changed[] = (int) $article->getId();
            }
        }
        $this->models->flush();

        return $changed;
    }

    /**
     * @param list<int> $articleIds
     *
     * @return list<int>
     */
    private function assigned(int $categoryId, array $articleIds): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT articleID FROM s_articles_categories WHERE categoryID = ? AND articleID IN (?)',
            [$categoryId, $articleIds],
            [ParameterType::INTEGER, ArrayParameterType::INTEGER]
        ));
    }

    /**
     * @param list<int> $articleIds
     */
    private function renew(int $categoryId, array $articleIds): void
    {
        if ($articleIds !== []) {
            $this->pages->articles($articleIds);
            $this->pages->categories($categoryId);
        }
    }
}
