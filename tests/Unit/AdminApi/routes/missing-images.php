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
 * Admin API, module "missing-images": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'missing_images.overview' => ['GET /v1/missing-images/overview', 'article:read'],
    'missing_images.variants.schema' => ['GET /v1/missing-images/variants/schema', 'article:read'],
    'missing_images.variants' => ['GET /v1/missing-images/variants', 'article:read'],
    'missing_images.originals.schema' => ['GET /v1/missing-images/originals/schema', 'article:read'],
    'missing_images.originals' => ['GET /v1/missing-images/originals', 'article:read'],
];
