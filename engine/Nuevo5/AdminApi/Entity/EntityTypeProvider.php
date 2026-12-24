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

namespace Nuevo5\AdminApi\Entity;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Entity types whose number is only known at runtime, e.g. one per content type (tag
 * "nuevo5.admin_api.entity_type_provider").
 */
#[PluginApi]
interface EntityTypeProvider
{
    /**
     * @return iterable<EntityType>
     */
    public function types(): iterable;
}
