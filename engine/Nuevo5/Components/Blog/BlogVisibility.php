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

use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * The conditions under which the shop shows a blog article: the same for listing, detail page, comments, emotions,
 * sitemap and search.
 */
final class BlogVisibility
{
    /**
     * Article active and released for the shop, display date reached, category as in {@see restrictCategories()}
     */
    public static function restrict(QueryBuilder $query, ShopContextInterface $context, string $blog = 'blog', string $category = 'category'): void
    {
        self::restrictCategories($query, $context, $category);
        $query->andWhere($blog . '.active = 1')
            ->andWhere($blog . '.display_date <= :visibleNow')
            ->andWhere($blog . '.shop_ids IS NULL OR ' . $blog . '.shop_ids LIKE :visibleShop')
            ->setParameter('visibleNow', (new DateTime())->format('Y-m-d H:i:s'));
    }

    /**
     * Active blog category below the main category of the shop, released for the shop and the customer group
     */
    public static function restrictCategories(QueryBuilder $query, ShopContextInterface $context, string $category = 'category'): void
    {
        $query->andWhere($category . '.active = 1')
            ->andWhere($category . '.blog = 1')
            ->andWhere($category . '.path LIKE :visibleRoot')
            ->andWhere($category . '.shops IS NULL OR ' . $category . '.shops LIKE :visibleShop')
            ->andWhere('NOT EXISTS (SELECT 1 FROM s_categories_avoid_customergroups avoided WHERE avoided.categoryID = ' . $category . '.id AND avoided.customergroupID = :visibleGroup)')
            ->setParameter('visibleRoot', '%|' . $context->getShop()->getCategory()->getId() . '|%')
            ->setParameter('visibleShop', '%|' . $context->getShop()->getId() . '|%')
            ->setParameter('visibleGroup', $context->getCurrentCustomerGroup()->getId());
    }

    public static function isVisible(Connection $connection, int $blogId, ShopContextInterface $context): bool
    {
        return self::visibleIds($connection, [$blogId], $context) !== [];
    }

    /**
     * @param array<int> $blogIds
     *
     * @return list<int>
     */
    public static function visibleIds(Connection $connection, array $blogIds, ShopContextInterface $context): array
    {
        if ($blogIds === []) {
            return [];
        }

        $query = $connection->createQueryBuilder()
            ->select('blog.id')
            ->from('s_blog', 'blog')
            ->innerJoin('blog', 's_categories', 'category', 'category.id = blog.category_id')
            ->where('blog.id IN (:blogIds)')
            ->setParameter('blogIds', $blogIds, ArrayParameterType::INTEGER);
        self::restrict($query, $context);

        return array_map(intval(...), $query->executeQuery()->fetchFirstColumn());
    }

    /**
     * @param array<int> $categoryIds
     *
     * @return list<int>
     */
    public static function visibleCategoryIds(Connection $connection, array $categoryIds, ShopContextInterface $context): array
    {
        $query = $connection->createQueryBuilder()
            ->select('category.id')
            ->from('s_categories', 'category')
            ->where('category.id IN (:categoryIds)')
            ->setParameter('categoryIds', $categoryIds, ArrayParameterType::INTEGER);
        self::restrictCategories($query, $context);

        return array_map(intval(...), $query->executeQuery()->fetchFirstColumn());
    }
}
