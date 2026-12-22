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
 * Admin API, module "shop-themes": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'shop_themes.list' => ['GET /v1/shop-themes', 'theme:read'],
    'shop_themes.create' => ['POST /v1/shop-themes', 'theme:createTheme'],
    'shop_themes.refresh' => ['POST /v1/shop-themes/refresh', 'theme:read'],
    'shop_themes.upload' => ['POST /v1/shop-themes/uploads', 'theme:uploadTheme'],
    'shop_themes.delete' => ['DELETE /v1/shop-themes/{id}', 'theme:createTheme'],
    'shop_themes.image' => ['GET /v1/shop-themes/{id}/image', 'theme:read'],
    'shop_themes.assign' => ['PUT /v1/shop-themes/assignments/{shopId}', 'theme:changeTheme'],
    'shop_themes.preview' => ['POST /v1/shop-themes/previews', 'theme:preview'],
    'shop_themes.preview.stop' => ['DELETE /v1/shop-themes/previews/{shopId}', 'theme:preview'],
    'shop_themes.config' => ['GET /v1/shop-themes/{id}/config', 'theme:configureTheme'],
    'shop_themes.config.update' => ['PUT /v1/shop-themes/{id}/config', 'theme:configureTheme'],
    'shop_themes.config.check' => ['POST /v1/shop-themes/{id}/config/check', 'theme:configureTheme'],
    'shop_themes.config_sets' => ['GET /v1/shop-themes/{id}/config-sets', 'theme:configureTheme'],
    'shop_themes.settings' => ['GET /v1/shop-themes/settings', 'theme:configureSystem'],
    'shop_themes.settings.update' => ['PUT /v1/shop-themes/settings', 'theme:configureSystem'],
];
