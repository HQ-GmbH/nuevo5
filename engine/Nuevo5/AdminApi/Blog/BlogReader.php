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
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Listing\ListQuery;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Shop\PageAddresses;
use Shopware\Components\Model\ModelManager;
use Shopware_Components_Config;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads the blog articles for list and form.
 *
 * @phpstan-import-type Medium from MediaLibrary
 *
 * @phpstan-type BlogParts array{tags: list<string>, mediaIds: list<int>, marked: list<int>, articleIds: list<int>}
 */
final class BlogReader
{
    /**
     * One pass over the comments instead of one for each article: the table has no index on the article.
     */
    private const COMMENT_COUNTS = '(SELECT blog_id, COUNT(*) AS total, SUM(active = 0) AS pending FROM s_blog_comments GROUP BY blog_id)';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly MediaLibrary $media,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'b.id', ListColumn::TYPE_INTEGER),
            new ListColumn('title', 'b.title', searchable: true),
            new ListColumn('shortDescription', 'b.short_description', sortable: false, filterable: false, searchable: true),
            new ListColumn('active', 'b.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('planned', \sprintf("(b.active = 1 AND b.display_date > '%s')", date('Y-m-d H:i:s')), ListColumn::TYPE_BOOLEAN),
            new ListColumn('displayDate', 'b.display_date', ListColumn::TYPE_DATETIME),
            new ListColumn('category', 'c.description', filterable: false),
            new ListColumn('categoryId', 'b.category_id', ListColumn::TYPE_INTEGER, operators: ['eq', 'in']),
            // The category or any category below it
            new ListColumn('branchId', 'a.id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in'], exists: "FROM s_categories a WHERE (a.id = b.category_id OR c.path LIKE CONCAT('%|', a.id, '|%'))"),
            new ListColumn('author', 'u.name'),
            new ListColumn('authorId', 'b.author_id', ListColumn::TYPE_INTEGER, operators: ['eq', 'in']),
            new ListColumn('views', 'COALESCE(b.views, 0)', ListColumn::TYPE_INTEGER),
            new ListColumn('pendingComments', 'COALESCE(k.pending, 0)', ListColumn::TYPE_INTEGER),
            new ListColumn('comments', 'COALESCE(k.total, 0)', ListColumn::TYPE_INTEGER),
            new ListColumn('tag', 't.name', sortable: false, searchable: true, exists: 'FROM s_blog_tags t WHERE t.blog_id = b.id'),
            // Articles without a selection of shops belong to every shop
            new ListColumn('shopId', 's.id', ListColumn::TYPE_INTEGER, sortable: false, operators: ['eq', 'in'], exists: "FROM s_core_shops s WHERE (COALESCE(b.shop_ids, '') = '' OR LOCATE(CONCAT('|', s.id, '|'), b.shop_ids) > 0)"),
        ], '-displayDate', 'b.id');
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    public function list(ListQuery $query): array
    {
        $builder = $this->connection->createQueryBuilder()
            ->select('b.id', 'b.title', 'b.active', 'b.display_date', 'b.category_id', 'b.author_id', 'b.views', 'b.shop_ids', 'u.name AS author', 'k.pending', 'k.total')
            ->from('s_blog', 'b')
            ->leftJoin('b', 's_categories', 'c', 'c.id = b.category_id')
            ->leftJoin('b', 's_core_auth', 'u', 'u.id = b.author_id')
            ->leftJoin('b', self::COMMENT_COUNTS, 'k', 'k.blog_id = b.id');
        $total = self::definition()->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $paths = $this->categoryPaths(array_values(array_unique(array_map(static fn (array $row): int => (int) $row['category_id'], $rows))));
        $shops = $this->connection->fetchAllKeyValue('SELECT id, name FROM s_core_shops');

        return ListDefinition::result(array_map(static function (array $row) use ($paths, $shops): array {
            $shopIds = BlogInput::shopIds($row['shop_ids'] !== null ? (string) $row['shop_ids'] : null);

            return self::summary($row, $paths) + [
                'pendingComments' => (int) $row['pending'],
                'comments' => (int) $row['total'],
                'shopIds' => $shopIds,
                'shops' => array_map(static fn (int $id): string => (string) ($shops[$id] ?? '#' . $id), $shopIds),
            ];
        }, $rows), $total, $query, $rows);
    }

    /**
     * What list and form offer. Authors only with their names and categories only for the blog, so that nobody needs
     * the right to read users or categories for this.
     *
     * @return array{categories: list<array{id: int, parentId: int, name: string, path: string, active: bool, blog: bool}>, authors: list<array{id: int, name: string}>, templates: list<array{id: string, name: string}>, metaDescriptionLength: int}
     */
    public function formOptions(): array
    {
        $length = (int) $this->config->get('metaDescriptionLength');

        return [
            'categories' => $this->categories(),
            'authors' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'] !== '' ? (string) $row['name'] : (string) $row['username']],
                $this->connection->fetchAllAssociative('SELECT id, name, username FROM s_core_auth ORDER BY name, username, id')
            ),
            'templates' => $this->templates(),
            'metaDescriptionLength' => $length > 0 ? min($length, BlogInput::MAX_META_DESCRIPTION) : BlogInput::MAX_META_DESCRIPTION,
        ];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function templates(): array
    {
        return BlogInput::templates((string) $this->config->get('blogdetailtemplates'));
    }

    /**
     * @return array<string, mixed>|null row of s_blog
     */
    public function row(int $id, bool $lock = false): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM s_blog WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]) ?: null;
    }

    /**
     * Tags, pictures and articles assigned to a blog article.
     *
     * @return BlogParts
     */
    public function parts(int $id): array
    {
        $media = $this->connection->fetchAllAssociative('SELECT media_id, preview FROM s_blog_media WHERE blog_id = ? ORDER BY id', [$id]);
        $ids = static fn (array $rows): array => array_values(array_unique(array_map(static fn (array $row): int => (int) $row['media_id'], $rows)));

        return [
            'tags' => array_values(array_map(strval(...), $this->connection->fetchFirstColumn('SELECT name FROM s_blog_tags WHERE blog_id = ? ORDER BY id', [$id]))),
            'mediaIds' => $ids($media),
            'marked' => $ids(array_filter($media, static fn (array $row): bool => (int) $row['preview'] === 1)),
            'articleIds' => array_values(array_unique(array_map(intval(...), $this->connection->fetchFirstColumn('SELECT article_id FROM s_blog_assigned_articles WHERE blog_id = ? ORDER BY id', [$id])))),
        ];
    }

    /**
     * The table has no time of change. Calls of the page and comments are no change of the article.
     *
     * @param array<string, mixed> $row
     * @param BlogParts            $parts
     */
    public function changed(array $row, array $parts): string
    {
        unset($row['views']);
        $attributes = $this->connection->fetchAssociative('SELECT * FROM s_blog_attributes WHERE blog_id = ?', [$row['id']]) ?: [];
        unset($attributes['id'], $attributes['blog_id']);

        return ChangeGuard::fingerprint(['row' => $row, 'attributes' => array_filter($attributes, static fn (mixed $value): bool => $value !== null)] + $parts);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id, Request $request, AdminApiContext $context): array
    {
        $row = $this->row($id) ?? throw ProblemException::notFound('Unknown blog article.');
        $stored = $row;
        $parts = $this->parts($id);
        $row['author'] = $row['author_id'] !== null ? $this->connection->fetchOne('SELECT name FROM s_core_auth WHERE id = ?', [$row['author_id']]) ?: null : null;
        $comments = $this->connection->fetchAssociative('SELECT COUNT(*) AS total, SUM(active = 0) AS pending FROM s_blog_comments WHERE blog_id = ?', [$id]) ?: [];
        $media = $this->media->byIds($parts['mediaIds']);

        return self::summary($row, $this->categoryPaths([(int) $row['category_id']])) + [
            'pendingComments' => (int) ($comments['pending'] ?? 0),
            'comments' => (int) ($comments['total'] ?? 0),
            'categoryActive' => $this->isCategoryActive((int) $row['category_id']),
            'shopIds' => BlogInput::shopIds($row['shop_ids'] !== null ? (string) $row['shop_ids'] : null),
            'shortDescription' => (string) $row['short_description'],
            'description' => (string) $row['description'],
            'template' => (string) $row['template'],
            'metaTitle' => (string) $row['meta_title'],
            'metaKeywords' => (string) $row['meta_keywords'],
            'metaDescription' => (string) $row['meta_description'],
            'tags' => $parts['tags'],
            'mediaIds' => $parts['mediaIds'],
            'previewMediaId' => BlogInput::preview(array_values(array_filter($parts['mediaIds'], static fn (int $mediaId): bool => isset($media[$mediaId]))), null, $parts['marked']),
            'media' => array_values(array_intersect_key($media, array_flip($parts['mediaIds']))),
            'articleIds' => $parts['articleIds'],
            'attributes' => (object) $this->attributes->values(BlogInput::ATTRIBUTE_TABLE, $id, $this->attributeFields($context)),
            'addresses' => $this->addresses($row, $request),
            'changed' => $this->changed($stored, $parts),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attributeFields(AdminApiContext $context): array
    {
        return $this->attributes->describe(BlogInput::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, string>   $paths
     *
     * @return array<string, mixed>
     */
    private static function summary(array $row, array $paths): array
    {
        $categoryId = (int) $row['category_id'];

        return [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
            'active' => (int) $row['active'] === 1,
            'planned' => (int) $row['active'] === 1 && (string) $row['display_date'] > date('Y-m-d H:i:s'),
            'displayDate' => str_starts_with((string) $row['display_date'], '0000-00-00') ? null : (string) $row['display_date'],
            'categoryId' => $categoryId > 0 ? $categoryId : null,
            'category' => $paths[$categoryId] ?? null,
            'authorId' => $row['author_id'] !== null ? (int) $row['author_id'] : null,
            'author' => \is_string($row['author']) ? $row['author'] : null,
            'views' => (int) $row['views'],
        ];
    }

    /**
     * Blog categories and the ones above them in the order of the shop.
     *
     * @return list<array{id: int, parentId: int, name: string, path: string, active: bool, blog: bool}>
     */
    private function categories(): array
    {
        $ids = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT id, path FROM s_categories WHERE blog = 1') as $id => $path) {
            array_push($ids, (int) $id, ...array_map(intval(...), array_filter(explode('|', (string) $path), ctype_digit(...))));
        }
        $rows = $this->connection->fetchAllAssociative('SELECT id, parent, description, active, blog FROM s_categories WHERE id IN (?) ORDER BY position, id', [array_values(array_unique($ids))], [ArrayParameterType::INTEGER]);
        $paths = $this->categoryPaths(array_map(static fn (array $row): int => (int) $row['id'], $rows));

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'parentId' => (int) $row['parent'],
            'name' => (string) $row['description'],
            'path' => $paths[(int) $row['id']] ?? '',
            'active' => (int) $row['active'] === 1,
            'blog' => (int) $row['blog'] === 1,
        ], $rows);
    }

    /**
     * Names from the main category down, e.g. "Deutsch > Magazin > Trends".
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    private function categoryPaths(array $ids): array
    {
        $above = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, path FROM s_categories WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]) as $row) {
            // The path is stored from the parent up
            $above[(int) $row['id']] = array_reverse(array_map(intval(...), array_filter(explode('|', (string) $row['path']), ctype_digit(...))));
        }
        $names = $this->connection->fetchAllKeyValue('SELECT id, description FROM s_categories WHERE id IN (?)', [array_values(array_unique([...array_keys($above), ...array_merge([], ...array_values($above))]))], [ArrayParameterType::INTEGER]);
        $paths = [];
        foreach ($above as $id => $parents) {
            $paths[$id] = implode(' > ', array_filter(array_map(static fn (int $category): string => (string) ($names[$category] ?? ''), [...$parents, $id]), static fn (string $name): bool => $name !== ''));
        }

        return $paths;
    }

    private function isCategoryActive(int $id): bool
    {
        return (int) $this->connection->fetchOne('SELECT active FROM s_categories WHERE id = ?', [$id]) === 1;
    }

    /**
     * Address of the article in the active shops that show it; none while nobody can see it.
     *
     * @param array<string, mixed> $row
     *
     * @return list<array{shopId: int, shop: string, url: string, seo: bool}>
     */
    private function addresses(array $row, Request $request): array
    {
        $categoryId = (int) $row['category_id'];
        if ((int) $row['active'] !== 1 || (string) $row['display_date'] > date('Y-m-d H:i:s') || !$this->isCategoryActive($categoryId)) {
            return [];
        }
        $id = (int) $row['id'];
        $shopIds = array_map(intval(...), $this->connection->fetchFirstColumn(
            "SELECT s.id FROM s_core_shops s LEFT JOIN s_core_shops m ON m.id = s.main_id INNER JOIN s_categories c ON c.path LIKE CONCAT('%|', COALESCE(s.category_id, m.category_id), '|%') WHERE c.id = ?",
            [$categoryId]
        ));
        $only = BlogInput::shopIds($row['shop_ids'] !== null ? (string) $row['shop_ids'] : null);
        $shopIds = array_values($only === [] ? $shopIds : array_intersect($shopIds, $only));

        return $shopIds === [] ? [] : (new PageAddresses($this->connection, $this->models))
            ->find('sViewport=blog&sAction=detail&sCategory=' . $categoryId . '&blogArticle=' . $id, 'blog/detail/sCategory/' . $categoryId . '/blogArticle/' . $id, $shopIds, $request->getSchemeAndHttpHost());
    }
}
