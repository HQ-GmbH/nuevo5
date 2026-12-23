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

/**
 * Tile that is only there while it has something to say, e.g. the setup checklist. While it is missing, it keeps its place
 * in the selection of the users.
 */
interface ConditionalTile extends DashboardTile
{
    /**
     * Asked with every call of the start page, so only a few quick queries. Checked after the rights.
     */
    public function isNeeded(AdminApiContext $context): bool;
}
