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
 * Tile of the start page (docs/backend/dashboard.md). Tag "nuevo5.admin_api.dashboard_tile"; plugins register their
 * tiles in the same way and describe the content with {@see TileContent}.
 *
 * Every tile is loaded with a request of its own and with a time limit for its queries, so a slow or broken tile does
 * not hold up the others.
 *
 * @phpstan-import-type Rights from RegisteredRights
 */
#[PluginApi]
interface DashboardTile
{
    /**
     * Unique name, lower case letters, digits and hyphens. Plugins put their name in front ("acme-returns"). It is stored
     * in the settings of the users, so it must not change.
     */
    public function name(): string;

    /**
     * One of these rights is needed; checked before load() is called.
     *
     * @return Rights
     */
    public function rights(): array;

    /**
     * @param string $language "de" or "en"
     */
    public function info(string $language): TileInfo;

    /**
     * Data of the tile. Reads only, with a limit for every list.
     *
     * @return array<string, mixed>
     */
    public function load(AdminApiContext $context, string $language): array;
}
