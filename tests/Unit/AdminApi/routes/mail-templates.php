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
 * Admin API, module "mail-templates": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'mail_templates.list' => ['GET /v1/mail-templates', 'mail:read'],
    'mail_templates.create' => ['POST /v1/mail-templates', 'mail:create'],
    'mail_templates.delete_many' => ['POST /v1/mail-templates/delete', 'mail:delete'],
    'mail_templates.detail' => ['GET /v1/mail-templates/{id}', 'mail:read'],
    'mail_templates.update' => ['PUT /v1/mail-templates/{id}', 'mail:update'],
    'mail_templates.delete' => ['DELETE /v1/mail-templates/{id}', 'mail:delete'],
    'mail_templates.duplicate' => ['POST /v1/mail-templates/{id}/duplicate', 'mail:create'],
    'mail_templates.preview' => ['GET /v1/mail-templates/{id}/preview', 'mail:read'],
    'mail_templates.preview_draft' => ['POST /v1/mail-templates/{id}/preview', 'mail:update'],
    'mail_templates.test_mail' => ['POST /v1/mail-templates/{id}/test-mail', 'mail:update'],
    'mail_templates.variables' => ['GET /v1/mail-templates/{id}/variables', 'mail:read'],
    'mail_templates.attachments' => ['GET /v1/mail-templates/{id}/attachments', 'mail:read'],
    'mail_templates.attachments_add' => ['POST /v1/mail-templates/{id}/attachments', 'mail:update'],
    'mail_templates.attachments_move' => ['PUT /v1/mail-templates/{id}/attachments/{attachmentId}', 'mail:update'],
    'mail_templates.attachments_delete' => ['POST /v1/mail-templates/{id}/attachments/delete', 'mail:update'],
];
