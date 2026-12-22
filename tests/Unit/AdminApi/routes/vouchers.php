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
 * Admin API, module "vouchers": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'vouchers.list' => ['GET /v1/vouchers', 'voucher:read'],
    'vouchers.schema' => ['GET /v1/vouchers/schema', 'voucher:read'],
    'vouchers.form_options' => ['GET /v1/vouchers/form-options', 'voucher:read'],
    'vouchers.detail' => ['GET /v1/vouchers/{id}', 'voucher:read'],
    'vouchers.create' => ['POST /v1/vouchers', 'voucher:create'],
    'vouchers.update' => ['PUT /v1/vouchers/{id}', 'voucher:update'],
    'vouchers.delete' => ['DELETE /v1/vouchers/{id}', 'voucher:delete'],
    'vouchers.delete_many' => ['POST /v1/vouchers/delete', 'voucher:delete'],
    'vouchers.codes.list' => ['GET /v1/vouchers/{id}/codes', 'voucher:read'],
    'vouchers.codes.schema' => ['GET /v1/vouchers/{id}/codes/schema', 'voucher:read'],
    'vouchers.codes.update' => ['PUT /v1/vouchers/{id}/codes/{codeId}', 'voucher:generate'],
    'vouchers.codes.create' => ['POST /v1/vouchers/{id}/codes/runs', 'voucher:generate'],
    'vouchers.codes.cancel' => ['POST /v1/vouchers/{id}/codes/runs/{runId}/cancel', 'voucher:generate'],
    'vouchers.codes.resume' => ['POST /v1/vouchers/{id}/codes/runs/{runId}/resume', 'voucher:generate'],
];
