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
 * Admin API, module "article-variants": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'articles.configurator.groups' => ['GET /v1/articles/configurator/groups', 'article:read'],
    'articles.configurator.groups.create' => ['POST /v1/articles/configurator/groups', 'article:save'],
    'articles.configurator.groups.update' => ['PUT /v1/articles/configurator/groups/{id}', 'article:save'],
    'articles.configurator.groups.delete' => ['DELETE /v1/articles/configurator/groups/{id}', 'article:delete'],
    'articles.configurator.options.create' => ['POST /v1/articles/configurator/groups/{id}/options', 'article:save'],
    'articles.configurator.options.update' => ['PUT /v1/articles/configurator/options/{id}', 'article:save'],
    'articles.configurator.options.delete' => ['DELETE /v1/articles/configurator/options/{id}', 'article:delete'],
    'articles.configurator.sets' => ['GET /v1/articles/configurator/sets', 'article:read'],
    'articles.configurator' => ['GET /v1/articles/{id}/configurator', 'article:read'],
    'articles.configurator.update' => ['PUT /v1/articles/{id}/configurator', 'article:save'],
    'articles.configurator.load_set' => ['POST /v1/articles/{id}/configurator/load-set', 'article:save'],
    'articles.stock' => ['POST /v1/articles/stock', 'article:save'],
    'articles.variants' => ['GET /v1/articles/{id}/variants', 'article:read'],
    'articles.variants.generation' => ['GET /v1/articles/{id}/variants/generation', 'article:read'],
    'articles.variants.generate' => ['POST /v1/articles/{id}/variants/generate', 'article:save'],
    'articles.variants.delete' => ['POST /v1/articles/{id}/variants/delete', 'article:delete'],
    'articles.variants.delete_one' => ['DELETE /v1/articles/{id}/variants/{variantId}', 'article:delete'],
    'articles.variants.detail' => ['GET /v1/articles/{id}/variants/{variantId}', 'article:read'],
    'articles.variants.update' => ['PUT /v1/articles/{id}/variants/{variantId}', 'article:save'],
    'articles.variants.batch' => ['POST /v1/articles/{id}/variants/batch', 'article:save'],
    'articles.variants.main' => ['POST /v1/articles/{id}/variants/{variantId}/main', 'article:save'],
    'articles.variants.numbers' => ['POST /v1/articles/{id}/variants/numbers', 'article:save'],
    'articles.variants.apply_main_data' => ['POST /v1/articles/{id}/variants/apply-main-data', 'article:save'],
];
