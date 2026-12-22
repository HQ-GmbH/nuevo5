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
 * Admin API, module "mail-log": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'mail_log.list' => ['GET /v1/mail-log', 'maillog:read'],
    'mail_log.schema' => ['GET /v1/mail-log/schema', 'maillog:read'],
    'mail_log.detail' => ['GET /v1/mail-log/{id}', 'maillog:read'],
    'mail_log.content' => ['GET /v1/mail-log/{id}/content', 'maillog:read'],
    'mail_log.resend' => ['POST /v1/mail-log/{id}/resend', 'maillog:resend'],
    'mail_log.delete_many' => ['POST /v1/mail-log/delete', 'maillog:manage'],
    'mail_log.settings' => ['GET /v1/mail-log/settings', 'maillog:manage'],
    'mail_log.update_settings' => ['PUT /v1/mail-log/settings', 'maillog:manage'],
];
