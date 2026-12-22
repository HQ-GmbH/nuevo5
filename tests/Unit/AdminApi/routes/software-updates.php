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
 * Admin API, module "software-updates": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'software_updates.read' => ['GET /v1/software-updates', 'swagupdate:read'],
    'software_updates.settings.update' => ['PUT /v1/software-updates/settings', 'swagupdate:update'],
    'software_updates.search' => ['POST /v1/software-updates/search', 'swagupdate:update'],
    'software_updates.check' => ['POST /v1/software-updates/check', 'swagupdate:read'],
    'software_updates.download.step' => ['POST /v1/software-updates/download', 'swagupdate:update'],
    'software_updates.unpack.step' => ['POST /v1/software-updates/unpack', 'swagupdate:update'],
    'software_updates.start' => ['POST /v1/software-updates/start', 'swagupdate:update'],
    'software_updates.package.delete' => ['DELETE /v1/software-updates/package', 'swagupdate:update'],
];
