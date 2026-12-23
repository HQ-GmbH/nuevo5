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
 * Admin API, module "emotions": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'emotions.schema' => ['GET /v1/emotions/schema', 'emotion:read'],
    'emotions.list' => ['GET /v1/emotions', 'emotion:read'],
    'emotions.status' => ['PATCH /v1/emotions/{id}/status', 'emotion:update'],
    'emotions.delete' => ['DELETE /v1/emotions/{id}', 'emotion:delete'],
    'emotions.batch.delete' => ['POST /v1/emotions/batch-delete', 'emotion:delete'],
    'emotions.form_options' => ['GET /v1/emotions/form-options', 'emotion:read'],
    'emotions.components' => ['GET /v1/emotions/components', 'emotion:read'],
    'emotions.detail' => ['GET /v1/emotions/{id}', 'emotion:read'],
    'emotions.create' => ['POST /v1/emotions', 'emotion:create'],
    'emotions.update' => ['PUT /v1/emotions/{id}', 'emotion:update'],
    'emotions.duplicate' => ['POST /v1/emotions/{id}/duplicate', 'emotion:create'],
    'emotions.element_translation' => ['GET /v1/emotions/{id}/elements/{elementId}/translations/{shopId}', 'emotion:read'],
    'emotions.element_translation.update' => ['PUT /v1/emotions/{id}/elements/{elementId}/translations/{shopId}', 'emotion:update'],
    'emotions.templates' => ['GET /v1/emotion-templates', 'emotion:read'],
    'emotions.templates.create' => ['POST /v1/emotion-templates', 'emotion:create'],
    'emotions.templates.detail' => ['GET /v1/emotion-templates/{id}', 'emotion:read'],
    'emotions.templates.update' => ['PUT /v1/emotion-templates/{id}', 'emotion:update'],
    'emotions.templates.duplicate' => ['POST /v1/emotion-templates/{id}/duplicate', 'emotion:create'],
    'emotions.templates.delete' => ['DELETE /v1/emotion-templates/{id}', 'emotion:delete'],
    'emotions.templates.batch.delete' => ['POST /v1/emotion-templates/batch-delete', 'emotion:delete'],
];
