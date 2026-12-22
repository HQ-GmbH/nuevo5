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
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Listing\ListQuery;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Blog\Comment;
use Shopware\Models\Shop\Shop;
use Throwable;

/**
 * Comments of visitors on blog articles. The mail address is only part of a single comment, never of the list and its
 * export.
 */
final class BlogComments
{
    private const EXCERPT = 300;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ContentRefresh $refresh,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'k.id', ListColumn::TYPE_INTEGER),
            new ListColumn('active', 'k.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('created', 'k.creation_date', ListColumn::TYPE_DATETIME),
            new ListColumn('name', 'k.name', filterable: false, searchable: true),
            new ListColumn('headline', 'k.headline', filterable: false, searchable: true),
            new ListColumn('comment', 'k.comment', sortable: false, filterable: false, searchable: true),
            // Found by its address if someone asks for deletion; the address itself is not in the list
            new ListColumn('email', 'k.email', sortable: false, filterable: false, searchable: true),
            new ListColumn('points', 'k.points', ListColumn::TYPE_DECIMAL),
            new ListColumn('blogId', 'k.blog_id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in']),
            new ListColumn('blogTitle', 'b.title', filterable: false),
            new ListColumn('shop', 's.name', filterable: false),
            new ListColumn('shopId', 'k.shop_id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in']),
        ], '-created', 'k.id');
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    public function list(ListQuery $query): array
    {
        $builder = $this->connection->createQueryBuilder()
            ->select('k.id', 'k.blog_id', 'k.name', 'k.headline', 'k.comment', 'k.creation_date', 'k.active', 'k.points', 'k.shop_id', 'b.title', 's.name AS shop')
            ->from('s_blog_comments', 'k')
            // Comments of deleted articles belong to nothing
            ->innerJoin('k', 's_blog', 'b', 'b.id = k.blog_id')
            ->leftJoin('k', 's_core_shops', 's', 's.id = k.shop_id');
        $total = self::definition()->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(static function (array $row): array {
            $summary = self::summary($row);
            if (mb_strlen($summary['comment']) > self::EXCERPT) {
                $summary['comment'] = rtrim(mb_substr($summary['comment'], 0, self::EXCERPT)) . ' …';
            }

            return $summary;
        }, $rows), $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id): array
    {
        $row = $this->row($id) ?? throw ProblemException::notFound('Unknown comment.');

        return self::summary($row) + ['email' => (string) $row['email'], 'changed' => self::changed($row)];
    }

    /**
     * Shows or hides a comment and assigns it to another shop; the words of the visitor stay as they are.
     *
     * @param array<string, mixed> $body
     */
    public function update(int $id, array $body): void
    {
        $blogId = $this->transactional(function () use ($id, $body): int {
            $row = $this->row($id, true) ?? throw ProblemException::notFound('Unknown comment.');
            $body = ChangeGuard::check(self::changed($row), $body, 'The comment was changed in the meantime.');
            $comment = $this->model($id);
            $errors = [];
            foreach ($body as $name => $value) {
                if ($name === 'active' && \is_bool($value)) {
                    $comment->setActive($value);
                } elseif ($name === 'shopId' && ($value === null || \is_int($value))) {
                    $shop = $value !== null ? $this->models->find(Shop::class, $value) : null;
                    if ($value !== null && $shop === null && $value !== (int) $row['shop_id']) {
                        $errors[] = ['field' => 'shopId', 'code' => 'not_found'];
                    } elseif ($value !== (int) $row['shop_id'] || $row['shop_id'] === null) {
                        // The model maps the column twice
                        $comment->setShopId($value);
                        $comment->setShop($shop);
                    }
                } else {
                    $errors[] = ['field' => (string) $name, 'code' => \in_array($name, ['active', 'shopId'], true) ? 'type' : 'unknown'];
                }
            }
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            $this->models->flush();

            return (int) $row['blog_id'];
        });
        $this->renew([$blogId]);
    }

    /**
     * Shows several comments in the shop, or hides them again.
     *
     * @param list<int> $ids
     *
     * @return list<int> those that exist
     */
    public function setActive(array $ids, bool $active): array
    {
        return $this->change($ids, static function (Comment $comment) use ($active): void {
            $comment->setActive($active);
        });
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int> those that existed
     */
    public function delete(array $ids): array
    {
        return $this->change($ids, function (Comment $comment): void {
            $this->models->remove($comment);
        });
    }

    /**
     * All or none, in one transaction.
     *
     * @param list<int>               $ids
     * @param callable(Comment): void $change
     *
     * @return list<int>
     */
    private function change(array $ids, callable $change): array
    {
        $rows = $this->transactional(function () use ($ids, $change): array {
            $rows = $this->connection->fetchAllKeyValue('SELECT id, blog_id FROM s_blog_comments WHERE id IN (?) ORDER BY id FOR UPDATE', [$ids], [ArrayParameterType::INTEGER]);
            foreach (array_keys($rows) as $id) {
                $change($this->model((int) $id));
            }
            $this->models->flush();

            return $rows;
        });
        $this->renew(array_values(array_unique(array_map(intval(...), $rows))));

        return array_map(intval(...), array_keys($rows));
    }

    /**
     * Number and average of the comments stand on the article and in the lists.
     *
     * @param list<int> $blogIds
     */
    private function renew(array $blogIds): void
    {
        BlogPages::refresh($this->connection, $this->refresh, array_map(intval(...), $this->connection->fetchFirstColumn('SELECT DISTINCT category_id FROM s_blog WHERE id IN (?)', [$blogIds], [ArrayParameterType::INTEGER])));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->connection->fetchOne('SELECT id FROM s_blog_comments WHERE id = ? FOR UPDATE', [$id]);
        }

        return $this->connection->fetchAssociative(
            'SELECT k.*, b.title, s.name AS shop FROM s_blog_comments k INNER JOIN s_blog b ON b.id = k.blog_id LEFT JOIN s_core_shops s ON s.id = k.shop_id WHERE k.id = ?',
            [$id]
        ) ?: null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function changed(array $row): string
    {
        return ChangeGuard::fingerprint(['active' => (int) $row['active'], 'shopId' => $row['shop_id'] !== null ? (int) $row['shop_id'] : null]);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: int, blogId: int, blogTitle: string, name: string, headline: string, comment: string, created: string|null, active: bool, points: float, shopId: int|null, shop: string|null}
     */
    private static function summary(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'blogId' => (int) $row['blog_id'],
            'blogTitle' => (string) $row['title'],
            'name' => (string) $row['name'],
            'headline' => (string) $row['headline'],
            'comment' => (string) $row['comment'],
            'created' => str_starts_with((string) $row['creation_date'], '0000-00-00') ? null : (string) $row['creation_date'],
            'active' => (int) $row['active'] === 1,
            'points' => (float) $row['points'],
            'shopId' => $row['shop_id'] !== null ? (int) $row['shop_id'] : null,
            'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
        ];
    }

    private function model(int $id): Comment
    {
        return $this->models->find(Comment::class, $id) ?? throw ProblemException::notFound('Unknown comment.');
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transactional(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }
}
