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

namespace Nuevo5\AdminApi\Blog;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Blog\ProductBlogArticles;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article;
use Shopware\Models\Blog\Blog;
use Throwable;

/**
 * Blog articles of a product: the same assignment as "articleIds" of the blog article, from the side of the product.
 *
 * It belongs to the blog article (s_blog_assigned_articles), so every changed one is saved through its model and the
 * listeners run as after a change in the blog.
 */
final class ProductBlogAssignments
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly BlogReader $blog,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function read(int $productId, AdminApiContext $context): array
    {
        if ($this->connection->fetchOne('SELECT id FROM s_articles WHERE id = ?', [$productId]) === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT b.id, b.title, b.active, b.display_date, b.category_id FROM s_blog b
             WHERE b.id IN (SELECT a.blog_id FROM s_blog_assigned_articles a WHERE a.article_id = ?) ORDER BY b.display_date DESC, b.id DESC',
            [$productId]
        );
        $paths = $this->blog->categoryPaths(array_values(array_unique(array_map(static fn (array $row): int => (int) $row['category_id'], $rows))));
        $now = date('Y-m-d H:i:s');

        return [
            'changed' => self::changed(array_map(static fn (array $row): int => (int) $row['id'], $rows)),
            'blogArticles' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'active' => (int) $row['active'] === 1,
                'planned' => (int) $row['active'] === 1 && (string) $row['display_date'] > $now,
                'displayDate' => str_starts_with((string) $row['display_date'], '0000-00-00') ? null : (string) $row['display_date'],
                'category' => $paths[(int) $row['category_id']] ?? null,
            ], $rows),
            'shops' => $this->shops(),
            'canSave' => $context->isAllowed('blog', 'update'),
        ];
    }

    /**
     * @param array<string, mixed> $body "changed", "force", "blogArticleIds"
     */
    public function save(int $productId, array $body): void
    {
        // Read before the transaction, so that it reads nothing older than its locks
        $known = $this->assigned($productId, false);
        $this->connection->beginTransaction();
        try {
            $categoryIds = $this->change($productId, $body, $known);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
        if ($categoryIds !== []) {
            BlogPages::refresh($this->connection, $this->refresh, $categoryIds);
            $this->refresh->article($productId);
        }
    }

    /**
     * @param array<string, mixed> $body
     * @param list<int>            $known
     *
     * @return list<int> categories of the changed blog articles
     */
    private function change(int $productId, array $body, array $known): array
    {
        if ($this->connection->fetchOne('SELECT id FROM s_articles WHERE id = ? FOR UPDATE', [$productId]) === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $ids = \array_key_exists('blogArticleIds', $body) ? BlogInput::ids($body['blogArticleIds']) : 'required';
        // As in BlogWriter the blog article is locked before its assignments
        $locked = [...$known, ...(\is_array($ids) ? $ids : [])];
        $categories = $locked === [] ? [] : $this->connection->fetchAllKeyValue('SELECT id, category_id FROM s_blog WHERE id IN (?) ORDER BY id FOR UPDATE', [$locked], [ArrayParameterType::INTEGER]);
        $stored = $this->assigned($productId, true);
        $body = ChangeGuard::check(self::changed($stored), $body, 'The blog articles of the article were changed in the meantime.');

        $errors = [];
        foreach (array_keys(array_diff_key($body, ['blogArticleIds' => true])) as $name) {
            $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
        }
        $added = \is_array($ids) ? array_values(array_diff($ids, $stored)) : [];
        if (\is_string($ids)) {
            $errors[] = ['field' => 'blogArticleIds', 'code' => $ids];
        } elseif (array_diff_key(array_flip($added), $categories) !== []) {
            $errors[] = ['field' => 'blogArticleIds', 'code' => 'not_found'];
        } elseif ($this->isFull($added)) {
            $errors[] = ['field' => 'blogArticleIds', 'code' => 'full'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $changed = [...$added, ...array_values(array_diff($stored, \is_array($ids) ? $ids : []))];
        $product = $changed !== [] ? $this->models->find(Article::class, $productId) : null;
        foreach ($changed as $id) {
            $article = $this->models->find(Blog::class, $id);
            if ($article === null || $product === null) {
                throw ProblemException::notFound('Unknown blog article.');
            }
            $assigned = $article->getAssignedArticles();
            if (\in_array($id, $added, true)) {
                $assigned->add($product);
            } else {
                // Old data can contain the same product twice
                foreach ($assigned->toArray() as $key => $other) {
                    if ($other === $product) {
                        $assigned->remove($key);
                    }
                }
            }
            // The assignment is in another table: without this there would be no preUpdate and postUpdate
            $this->models->getUnitOfWork()->scheduleForUpdate($article);
        }
        $this->models->flush();

        return array_map(static fn (int $id): int => (int) ($categories[$id] ?? 0), $changed);
    }

    /**
     * @return list<int> blog articles in the order of their ids
     */
    private function assigned(int $productId, bool $lock): array
    {
        $ids = array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT b.id FROM s_blog_assigned_articles a INNER JOIN s_blog b ON b.id = a.blog_id WHERE a.article_id = ? ORDER BY b.id' . ($lock ? ' FOR UPDATE' : ''),
            [$productId]
        ));

        return array_values(array_unique($ids));
    }

    /**
     * @param list<int> $ids
     */
    private static function changed(array $ids): string
    {
        sort($ids);

        return ChangeGuard::fingerprint(['blogArticleIds' => $ids]);
    }

    /**
     * Whether one of the blog articles has no room for another product (limit of "articleIds" of the blog article).
     *
     * @param list<int> $ids
     */
    private function isFull(array $ids): bool
    {
        return $ids !== [] && $this->connection->fetchOne(
            'SELECT blog_id FROM s_blog_assigned_articles WHERE blog_id IN (?) GROUP BY blog_id HAVING COUNT(DISTINCT article_id) >= ? LIMIT 1',
            [$ids, BlogInput::MAX_RECORDS],
            [ArrayParameterType::INTEGER]
        ) !== false;
    }

    /**
     * Active shops that show blog articles on the product page. A shop without a value of its own inherits it.
     *
     * @return list<string>
     */
    private function shops(): array
    {
        $shops = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT s.name, COALESCE(v.value, m.value, d.value, e.value) AS value
             FROM s_core_config_elements e
             CROSS JOIN s_core_shops s
             LEFT JOIN s_core_config_values v ON v.element_id = e.id AND v.shop_id = s.id
             LEFT JOIN s_core_config_values m ON m.element_id = e.id AND m.shop_id = s.main_id
             LEFT JOIN s_core_config_values d ON d.element_id = e.id AND d.shop_id = 1
             WHERE e.name = ? AND s.active = 1
             ORDER BY s.position, s.id',
            [ProductBlogArticles::CONFIG_ACTIVE]
        ) as $row) {
            if (@unserialize((string) $row['value'], ['allowed_classes' => false])) {
                $shops[] = (string) $row['name'];
            }
        }

        return $shops;
    }
}
