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

namespace Nuevo5\AdminApi\Dashboard;

use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Row of the tile "Zu erledigen": something that waits for the user, with a number and a link. Tag
 * "nuevo5.admin_api.dashboard_task", also for plugins (docs/backend/dashboard.md).
 *
 * @phpstan-import-type Rights from RegisteredRights
 */
#[PluginApi]
interface DashboardTask
{
    /**
     * Unique name, lower case letters, digits and hyphens; plugins put their name in front.
     */
    public function name(): string;

    /**
     * Order in the tile, ascending; plugins use 100 and more.
     */
    public function position(): int;

    /**
     * One of these rights is needed; checked before load() is called.
     *
     * @return Rights
     */
    public function rights(): array;

    /**
     * @param string $language "de" or "en"
     */
    public function load(AdminApiContext $context, string $language): TaskResult;
}
