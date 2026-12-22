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

/**
 * Cached pages that show the articles of a blog category: the category and its articles, the blog categories above it
 * (they list the articles of all categories below), the shopping worlds with a blog element or category teaser and the
 * pages of assigned products: these carry the ids of the blog categories (Nuevo5\Components\Blog\ProductBlogArticles).
 */
final class BlogPages
{
    /**
     * Fields of the elements of shopping worlds that name a category
     */
    private const EMOTION_FIELDS = ['blog_entry_selection', 'category_selection'];

    /**
     * After the commit; after an article was moved with its former and its new category.
     *
     * @param array<int|null> $categoryIds
     */
    public static function refresh(Connection $connection, ContentRefresh $refresh, array $categoryIds): void
    {
        $categoryIds = array_values(array_unique(array_filter(array_map(intval(...), $categoryIds))));
        if ($categoryIds === []) {
            return;
        }
        $above = [];
        foreach ($connection->fetchFirstColumn('SELECT path FROM s_categories WHERE id IN (?)', [$categoryIds], [ArrayParameterType::INTEGER]) as $path) {
            array_push($above, ...array_map(intval(...), array_filter(explode('|', (string) $path), ctype_digit(...))));
        }
        $all = array_values(array_unique([...$categoryIds, ...$above]));
        $blogs = $connection->fetchFirstColumn('SELECT id FROM s_categories WHERE blog = 1 AND id IN (?)', [$all], [ArrayParameterType::INTEGER]);
        foreach (array_unique([...$categoryIds, ...array_map(intval(...), $blogs)]) as $id) {
            $refresh->category($id);
        }
        foreach ($connection->fetchFirstColumn(
            'SELECT DISTINCT v.emotionID FROM s_emotion_element_value v INNER JOIN s_library_component_field f ON f.id = v.fieldID WHERE f.name IN (?) AND v.value IN (?)',
            [self::EMOTION_FIELDS, array_map(strval(...), $all)],
            [ArrayParameterType::STRING, ArrayParameterType::STRING]
        ) as $id) {
            $refresh->emotion((int) $id);
        }
    }
}
