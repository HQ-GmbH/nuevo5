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
 * Admin API, module "blog": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'blog.articles.list' => ['GET /v1/blog/articles', 'blog:read'],
    'blog.articles.schema' => ['GET /v1/blog/articles/schema', 'blog:read'],
    'blog.form_options' => ['GET /v1/blog/form-options', 'blog:read'],
    'blog.articles.detail' => ['GET /v1/blog/articles/{id}', 'blog:read'],
    'blog.articles.create' => ['POST /v1/blog/articles', 'blog:create'],
    'blog.articles.update' => ['PUT /v1/blog/articles/{id}', 'blog:update'],
    'blog.articles.duplicate' => ['POST /v1/blog/articles/{id}/duplicate', 'blog:create'],
    'blog.articles.delete' => ['DELETE /v1/blog/articles/{id}', 'blog:delete'],
    'blog.articles.delete_many' => ['POST /v1/blog/articles/delete', 'blog:delete'],
    'blog.product' => ['GET /v1/articles/{id}/blog-articles', 'blog:read'],
    'blog.product.update' => ['PUT /v1/articles/{id}/blog-articles', 'blog:update'],
    'blog.comments.list' => ['GET /v1/blog/comments', 'blog:comments'],
    'blog.comments.schema' => ['GET /v1/blog/comments/schema', 'blog:comments'],
    'blog.comments.detail' => ['GET /v1/blog/comments/{id}', 'blog:comments'],
    'blog.comments.update' => ['PUT /v1/blog/comments/{id}', 'blog:comments'],
    'blog.comments.status' => ['POST /v1/blog/comments/status', 'blog:comments'],
    'blog.comments.delete' => ['POST /v1/blog/comments/delete', 'blog:comments'],
];
