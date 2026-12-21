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

/*
 * Admin API, module "articles": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'articles.list' => ['GET /v1/articles', 'articlelist:read'],
    'articles.schema' => ['GET /v1/articles/schema', 'articlelist:read'],
    'articles.delete' => ['DELETE /v1/articles/{id}', 'article:delete'],
    'articles.delete_many' => ['POST /v1/articles/delete', 'article:delete'],
    'articles.detail' => ['GET /v1/articles/{id}', 'article:read'],
    'articles.form_options' => ['GET /v1/articles/form-options', 'article:read'],
    'articles.number_check' => ['GET /v1/articles/number-check', 'article:read'],
    'articles.price_history' => ['GET /v1/articles/{id}/price-history', 'article:read'],
    'articles.update' => ['PUT /v1/articles/{id}', 'article:save'],
    'articles.create' => ['POST /v1/articles', 'article:save'],
    'articles.duplicate' => ['POST /v1/articles/{id}/duplicate', 'article:save'],
    'articles.category_tree' => ['GET /v1/articles/category-tree', 'article:read'],
    'articles.category_search' => ['GET /v1/articles/category-search', 'article:read'],
    'articles.categories' => ['GET /v1/articles/{id}/categories', 'article:read'],
    'articles.categories.update' => ['PUT /v1/articles/{id}/categories', 'article:save'],
    'articles.images' => ['GET /v1/articles/{id}/images', 'article:read'],
    'articles.images.update' => ['PUT /v1/articles/{id}/images', 'article:save'],
    'articles.media' => ['GET /v1/articles/media', 'mediamanager:read'],
    'articles.media.upload' => ['POST /v1/articles/media', 'mediamanager:upload'],
    // Properties, cross-selling, links, downloads, legal information (C3c7 to C3c9)
    'articles.property_groups' => ['GET /v1/articles/property-groups', 'article:read'],
    'articles.property_values' => ['GET /v1/articles/property-values', 'article:read'],
    'articles.properties' => ['GET /v1/articles/{id}/properties', 'article:read'],
    'articles.properties.update' => ['PUT /v1/articles/{id}/properties', 'article:save'],
    'articles.cross_selling' => ['GET /v1/articles/{id}/cross-selling', 'article:read'],
    'articles.cross_selling.update' => ['PUT /v1/articles/{id}/cross-selling', 'article:save'],
    'articles.cross_selling.article_options' => ['GET /v1/articles/{id}/cross-selling/article-options', 'article:read'],
    'articles.cross_selling.stream_options' => ['GET /v1/articles/cross-selling/stream-options', 'article:read'],
    'articles.legal' => ['GET /v1/articles/{id}/legal', 'article:read'],
    'articles.legal.update' => ['PUT /v1/articles/{id}/legal', 'article:save'],
    // Translations, SEO and preview in the shop (C3c10)
    'articles.translations' => ['GET /v1/articles/{id}/translations', 'article:read'],
    'articles.translations.shop' => ['GET /v1/articles/{id}/translations/{shopId}', 'article:read'],
    'articles.translations.shop.update' => ['PUT /v1/articles/{id}/translations/{shopId}', 'article:save'],
    'articles.translations.variants' => ['GET /v1/articles/{id}/translations/{shopId}/variants', 'article:read'],
    'articles.translations.variants.update' => ['PUT /v1/articles/{id}/translations/{shopId}/variants', 'article:save'],
    'articles.translations.configurator' => ['GET /v1/articles/{id}/translations/{shopId}/configurator', 'article:read'],
    'articles.translations.configurator.update' => ['PUT /v1/articles/{id}/translations/{shopId}/configurator', 'article:save'],
    'articles.seo' => ['GET /v1/articles/{id}/seo', 'article:read'],
    'articles.preview' => ['POST /v1/articles/{id}/preview', 'article:read'],
    // C3c11: ESD and statistic
    'articles.esd' => ['GET /v1/articles/{id}/esd', 'article:read'],
    'articles.esd.create' => ['POST /v1/articles/{id}/esd', 'article:save'],
    'articles.esd.update' => ['PUT /v1/articles/{id}/esd/{esdId}', 'article:save'],
    'articles.esd.delete' => ['DELETE /v1/articles/{id}/esd/{esdId}', 'article:save'],
    'articles.esd.serials' => ['GET /v1/articles/{id}/esd/{esdId}/serials', 'article:read'],
    'articles.esd.serials.add' => ['POST /v1/articles/{id}/esd/{esdId}/serials', 'article:save'],
    'articles.esd.serials.delete' => ['POST /v1/articles/{id}/esd/{esdId}/serials/delete', 'article:save'],
    'articles.esd_files' => ['GET /v1/articles/esd-files', 'article:read'],
    'articles.esd_files.upload' => ['POST /v1/articles/esd-files', 'article:save'],
    'articles.esd_files.download' => ['GET /v1/articles/esd-files/download', 'article:read'],
    'articles.statistic' => ['GET /v1/articles/{id}/statistic', 'article:read'],
    'articles.category_options' => ['GET /v1/articles/category-options', 'articlelist:read'],
    'articles.filter_options' => ['GET /v1/articles/filter-options', 'articlelist:read'],
];
