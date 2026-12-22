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
 * Admin API, module "newsletters": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'newsletters.list' => ['GET /v1/newsletters', 'newslettermanager:read'],
    'newsletters.create' => ['POST /v1/newsletters', 'newslettermanager:write'],
    'newsletters.schema' => ['GET /v1/newsletters/schema', 'newslettermanager:read'],
    'newsletters.form_options' => ['GET /v1/newsletters/form-options', 'newslettermanager:read'],
    'newsletters.recipients.check' => ['POST /v1/newsletters/recipient-count', 'newslettermanager:read'],
    'newsletters.draft.preview' => ['POST /v1/newsletters/preview', 'newslettermanager:write'],
    'newsletters.test_mail' => ['POST /v1/newsletters/test-mail', 'newslettermanager:write'],
    'newsletters.recipients.list' => ['GET /v1/newsletters/recipients', 'newslettermanager:read'],
    'newsletters.recipients.create' => ['POST /v1/newsletters/recipients', 'newslettermanager:write'],
    'newsletters.recipients.schema' => ['GET /v1/newsletters/recipients/schema', 'newslettermanager:read'],
    'newsletters.recipients.move' => ['POST /v1/newsletters/recipients/move', 'newslettermanager:write'],
    'newsletters.recipients.delete_many' => ['POST /v1/newsletters/recipients/delete', 'newslettermanager:delete'],
    'newsletters.groups.list' => ['GET /v1/newsletters/groups', 'newslettermanager:read'],
    'newsletters.groups.create' => ['POST /v1/newsletters/groups', 'newslettermanager:write'],
    'newsletters.groups.update' => ['PUT /v1/newsletters/groups/{id}', 'newslettermanager:write'],
    'newsletters.groups.delete' => ['DELETE /v1/newsletters/groups/{id}', 'newslettermanager:delete'],
    'newsletters.senders.list' => ['GET /v1/newsletters/senders', 'newslettermanager:read'],
    'newsletters.senders.create' => ['POST /v1/newsletters/senders', 'newslettermanager:write'],
    'newsletters.senders.update' => ['PUT /v1/newsletters/senders/{id}', 'newslettermanager:write'],
    'newsletters.senders.delete' => ['DELETE /v1/newsletters/senders/{id}', 'newslettermanager:delete'],
    'newsletters.detail' => ['GET /v1/newsletters/{id}', 'newslettermanager:read'],
    'newsletters.update' => ['PUT /v1/newsletters/{id}', 'newslettermanager:write'],
    'newsletters.delete' => ['DELETE /v1/newsletters/{id}', 'newslettermanager:delete'],
    'newsletters.duplicate' => ['POST /v1/newsletters/{id}/duplicate', 'newslettermanager:write'],
    'newsletters.preview' => ['GET /v1/newsletters/{id}/preview', 'newslettermanager:read'],
    'newsletters.release' => ['POST /v1/newsletters/{id}/release', 'newslettermanager:write'],
    'newsletters.withdraw' => ['POST /v1/newsletters/{id}/withdraw', 'newslettermanager:write'],
];
