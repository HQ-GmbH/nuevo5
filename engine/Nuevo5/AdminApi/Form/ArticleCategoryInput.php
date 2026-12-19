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

namespace Nuevo5\AdminApi\Form;

/**
 * Categories of an article (step C3c4, docs/BACKEND-ARCHITEKTUR.md): the categories the article is assigned to
 * (s_articles_categories) and the SEO category per shop (s_articles_categories_seo), as the tab "Kategorien" of the
 * Ext JS article module. This class checks the form of a request; whether categories and shops exist is checked by
 * the controller against the database.
 *
 * Error codes: "type" (wrong JSON type), "min" (not a positive id), "duplicate" (id or shop twice), "length" (too many
 * categories), "not_assigned" (the SEO category is not one of the assigned categories; the article resource refuses
 * it as well).
 */
final class ArticleCategoryInput
{
    /**
     * Categories per article; the Ext JS module had no limit, shops assign a handful.
     */
    public const MAX_CATEGORIES = 1000;

    /**
     * "seoCategories" of the result keeps the index of the request, so that later checks can name the field.
     *
     * @return array{categories: list<int>, seoCategories: array<int, array{shopId: int, categoryId: int}>, errors: list<array{field: string, code: string}>}
     */
    public static function check(mixed $categories, mixed $seoCategories): array
    {
        $errors = [];
        $ids = [];
        if (!\is_array($categories) || !array_is_list($categories)) {
            $errors[] = ['field' => 'categories', 'code' => 'type'];
        } elseif (\count($categories) > self::MAX_CATEGORIES) {
            $errors[] = ['field' => 'categories', 'code' => 'length'];
        } else {
            foreach ($categories as $index => $id) {
                $field = 'categories.' . $index;
                if (!\is_int($id)) {
                    $errors[] = ['field' => $field, 'code' => 'type'];
                } elseif ($id < 2) {
                    // 1 is the root of the category tree, which cannot hold articles
                    $errors[] = ['field' => $field, 'code' => 'min'];
                } elseif (\in_array($id, $ids, true)) {
                    $errors[] = ['field' => $field, 'code' => 'duplicate'];
                } else {
                    $ids[] = $id;
                }
            }
        }

        $seo = [];
        if (!\is_array($seoCategories) || !array_is_list($seoCategories)) {
            $errors[] = ['field' => 'seoCategories', 'code' => 'type'];
        } else {
            $shops = [];
            foreach ($seoCategories as $index => $entry) {
                $field = 'seoCategories.' . $index;
                if (!\is_array($entry) || ($entry !== [] && array_is_list($entry))) {
                    $errors[] = ['field' => $field, 'code' => 'type'];
                    continue;
                }
                foreach (array_keys($entry) as $name) {
                    if ($name !== 'shopId' && $name !== 'categoryId') {
                        $errors[] = ['field' => $field . '.' . $name, 'code' => 'unknown'];
                    }
                }
                $shopId = $entry['shopId'] ?? null;
                $categoryId = $entry['categoryId'] ?? null;
                $valid = true;
                if (!\is_int($shopId) || $shopId < 1) {
                    $errors[] = ['field' => $field . '.shopId', 'code' => \is_int($shopId) ? 'min' : 'type'];
                    $valid = false;
                } elseif (\in_array($shopId, $shops, true)) {
                    $errors[] = ['field' => $field . '.shopId', 'code' => 'duplicate'];
                    $valid = false;
                }
                if (!\is_int($categoryId) || $categoryId < 1) {
                    $errors[] = ['field' => $field . '.categoryId', 'code' => \is_int($categoryId) ? 'min' : 'type'];
                    $valid = false;
                } elseif (!\in_array($categoryId, $ids, true)) {
                    $errors[] = ['field' => $field . '.categoryId', 'code' => 'not_assigned'];
                    $valid = false;
                }
                if ($valid && \is_int($shopId) && \is_int($categoryId)) {
                    $shops[] = $shopId;
                    $seo[$index] = ['shopId' => $shopId, 'categoryId' => $categoryId];
                }
            }
        }

        return ['categories' => $ids, 'seoCategories' => $seo, 'errors' => $errors];
    }

    /**
     * Ids of the parents of a category from its path ("|parent|grandparent|…|1|"), the root first, without the root
     * category 1 (which has no name in the shop).
     *
     * @return list<int>
     */
    public static function parentIds(string $path): array
    {
        $ids = [];
        foreach (array_reverse(explode('|', $path)) as $part) {
            if ($part !== '' && ctype_digit($part) && (int) $part > 1) {
                $ids[] = (int) $part;
            }
        }

        return $ids;
    }

    /**
     * Whether a category lies in the category tree of a shop: the shop's category itself or one below it.
     *
     * @param list<int> $parentIds parents of the category, see parentIds()
     */
    public static function inShopTree(int $categoryId, array $parentIds, ?int $shopCategoryId): bool
    {
        if ($shopCategoryId === null) {
            return false;
        }

        return $categoryId === $shopCategoryId || \in_array($shopCategoryId, $parentIds, true);
    }
}
