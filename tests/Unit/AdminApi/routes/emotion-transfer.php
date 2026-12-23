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
 * Admin API, module "emotion-transfer": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'emotions.presets' => ['GET /v1/emotion-presets', 'emotion:read'],
    'emotions.presets.detail' => ['GET /v1/emotion-presets/{id}', 'emotion:read'],
    'emotions.presets.create' => ['POST /v1/emotion-presets', 'emotion:create'],
    'emotions.presets.update' => ['PUT /v1/emotion-presets/{id}', 'emotion:update'],
    'emotions.presets.delete' => ['DELETE /v1/emotion-presets/{id}', 'emotion:delete'],
    'emotions.presets.assets' => ['POST /v1/emotion-presets/{id}/assets', 'emotion:create'],
    'emotions.presets.draft' => ['GET /v1/emotion-presets/{id}/draft', 'emotion:read'],
    'emotions.export' => ['POST /v1/emotions/{id}/export', 'emotion:read'],
    'emotions.import.running' => ['GET /v1/emotion-imports', 'emotion:create'],
    'emotions.import.upload' => ['POST /v1/emotion-imports', 'emotion:create'],
    'emotions.import.detail' => ['GET /v1/emotion-imports/{id}', 'emotion:create'],
    'emotions.import.start' => ['POST /v1/emotion-imports/{id}/start', 'emotion:create'],
    'emotions.import.remove' => ['DELETE /v1/emotion-imports/{id}', 'emotion:create'],
];
