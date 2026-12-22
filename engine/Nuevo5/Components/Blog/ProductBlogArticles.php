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

namespace Nuevo5\Components\Blog;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Bundle\StoreFrontBundle\Service\BlogServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\Compatibility\LegacyStructConverter;
use Shopware\Components\Routing\RouterInterface;
use Shopware_Components_Config;
use Shopware_Components_Translation;

/**
 * Blog articles on the product page: those the product is assigned to in the blog (s_blog_assigned_articles). Switched
 * off by default (basic settings, form "Blog", per shop).
 *
 * Only articles a visitor can also find in the blog of the shop: active, published, in this shop, in an active blog
 * category open to the customer group. The number of queries does not depend on the number of articles.
 *
 * @phpstan-type Candidate array{id: int, active: bool, displayDate: string, shopIds: string|null, categoryId: int, path: list<int>}
 */
final class ProductBlogArticles
{
    public const CONFIG_ACTIVE = 'nuevo5ProductBlogActive';
    public const CONFIG_LIMIT = 'nuevo5ProductBlogLimit';
    public const CONFIG_SORTING = 'nuevo5ProductBlogSorting';

    public const DEFAULT_LIMIT = 3;
    public const MAX_LIMIT = 12;

    /**
     * Value of the setting => order of the articles
     */
    private const SORTINGS = [
        'newest' => 'b.display_date DESC, b.id DESC',
        'oldest' => 'b.display_date, b.id',
        'popular' => 'COALESCE(b.views, 0) DESC, b.display_date DESC, b.id DESC',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly BlogServiceInterface $blogService,
        private readonly LegacyStructConverter $converter,
        private readonly RouterInterface $router,
        private readonly Shopware_Components_Translation $translations,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    public function isActive(): bool
    {
        return (bool) $this->config->get(self::CONFIG_ACTIVE);
    }

    /**
     * "categoryIds" are the categories the result depends on, also those of articles that are not visible now: with their
     * cache ids the product page is renewed when such an article or category changes.
     *
     * @return array{articles: list<array<string, mixed>>, categoryIds: list<int>}
     */
    public function load(int $productId, ShopContextInterface $context): array
    {
        $candidates = $this->isActive() ? $this->candidates($productId) : [];
        if ($candidates === []) {
            return ['articles' => [], 'categoryIds' => []];
        }

        $mainCategoryId = (int) $context->getShop()->getCategory()->getId();
        $visible = $this->visibleCategories($candidates, $context);
        $shop = '|' . $context->getShop()->getId() . '|';
        $now = date('Y-m-d H:i:s');
        $ids = [];
        $categoryIds = [];
        foreach ($candidates as $candidate) {
            // From the category up to the main category of the shop, which itself concerns every page
            $position = array_search($mainCategoryId, $candidate['path'], true);
            $branch = [$candidate['categoryId'], ...\array_slice($candidate['path'], 0, $position === false ? 0 : (int) $position)];
            array_push($categoryIds, ...$branch);
            // The same rules as for the lists of the blog
            if ($candidate['active'] && $candidate['displayDate'] <= $now && $position !== false
                && ($candidate['shopIds'] === null || str_contains($candidate['shopIds'], $shop))
                && ($visible[$candidate['categoryId']]['blog'] ?? false)
                && array_filter($branch, static fn (int $id): bool => !isset($visible[$id])) === []
            ) {
                $ids[] = $candidate['id'];
            }
        }
        $ids = \array_slice($this->withoutHiddenTranslations($ids, $context), 0, $this->limit());

        return [
            'articles' => $ids === [] ? [] : $this->articles($ids, $context),
            'categoryIds' => array_values(array_unique(array_filter($categoryIds))),
        ];
    }

    private function limit(): int
    {
        $limit = (int) $this->config->get(self::CONFIG_LIMIT);

        return $limit > 0 ? min($limit, self::MAX_LIMIT) : self::DEFAULT_LIMIT;
    }

    /**
     * Every blog article with this product, in the order of the setting.
     *
     * @return list<Candidate>
     */
    private function candidates(int $productId): array
    {
        $sorting = self::SORTINGS[(string) $this->config->get(self::CONFIG_SORTING)] ?? self::SORTINGS['newest'];

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'active' => (int) $row['active'] === 1,
            'displayDate' => (string) $row['display_date'],
            'shopIds' => $row['shop_ids'] !== null ? (string) $row['shop_ids'] : null,
            'categoryId' => (int) $row['category_id'],
            // Stored from the parent up
            'path' => array_values(array_map(intval(...), array_filter(explode('|', (string) $row['path']), ctype_digit(...)))),
        ], $this->connection->fetchAllAssociative(
            'SELECT b.id, b.active, b.display_date, b.shop_ids, b.category_id, c.path
             FROM s_blog b LEFT JOIN s_categories c ON c.id = b.category_id
             WHERE b.id IN (SELECT a.blog_id FROM s_blog_assigned_articles a WHERE a.article_id = ?)
             ORDER BY ' . $sorting,
            [$productId]
        ));
    }

    /**
     * Categories of the articles and those above them that are active and open to this shop and customer group.
     *
     * @param non-empty-list<Candidate> $candidates
     *
     * @return array<int, array{blog: bool}>
     */
    private function visibleCategories(array $candidates, ShopContextInterface $context): array
    {
        $ids = array_values(array_unique(array_merge(...array_map(static fn (array $candidate): array => [$candidate['categoryId'], ...$candidate['path']], $candidates))));
        $categories = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT c.id, c.blog FROM s_categories c
             WHERE c.id IN (:ids) AND c.active = 1 AND (c.shops IS NULL OR c.shops LIKE :shop)
             AND NOT EXISTS (SELECT 1 FROM s_categories_avoid_customergroups g WHERE g.categoryID = c.id AND g.customergroupID = :customerGroup)',
            ['ids' => $ids, 'shop' => '%|' . $context->getShop()->getId() . '|%', 'customerGroup' => $context->getCurrentCustomerGroup()->getId()],
            ['ids' => ArrayParameterType::INTEGER]
        ) as $row) {
            $categories[(int) $row['id']] = ['blog' => (int) $row['blog'] === 1];
        }

        return $categories;
    }

    /**
     * The translation of an article can switch it off for a language, as on its own page.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function withoutHiddenTranslations(array $ids, ShopContextInterface $context): array
    {
        $active = [];
        // The translation of the shop comes last and wins
        foreach ($ids === [] ? [] : array_filter([$context->getShop()->getFallbackId(), $context->getShop()->getId()]) as $shopId) {
            foreach ($this->translations->readBatch($shopId, 'blog', $ids) as $translation) {
                if (\is_array($translation['objectdata']) && \array_key_exists('active', $translation['objectdata'])) {
                    $active[(int) $translation['objectkey']] = !empty($translation['objectdata']['active']);
                }
            }
        }

        return array_values(array_filter($ids, static fn (int $id): bool => $active[$id] ?? true));
    }

    /**
     * @param non-empty-list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    private function articles(array $ids, ShopContextInterface $context): array
    {
        $articles = array_map($this->converter->convertBlogStruct(...), array_values($this->blogService->getList($ids, $context)));
        // One query for all addresses
        $links = $this->router->generateList(array_map(static fn (array $article): array => [
            'sViewport' => 'blog',
            'sAction' => 'detail',
            'sCategory' => $article['categoryId'],
            'blogArticle' => $article['id'],
        ], $articles));
        foreach ($articles as $index => $article) {
            $articles[$index]['link'] = $links[$index] ?? '';
        }

        return array_values(array_filter($articles, static fn (array $article): bool => $article['link'] !== ''));
    }
}
