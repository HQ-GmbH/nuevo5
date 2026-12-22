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

/**
 * The start page a user has put together: value of the user setting "nuevo5.home" (s_core_auth_config, read and written
 * with /v1/user-settings/{name}). Name, schema, default and size are what the module "user-settings" needs to offer it
 * (docs/backend/dashboard.md); it checks the value when writing and when reading.
 *
 * The list has the order of the tiles. It may name tiles the user cannot see at the moment, e.g. of a plugin that is
 * switched off; they keep their place. Tiles missing in the list are added by the user interface at their default place,
 * so the empty list is the default selection.
 */
final class HomeSettings
{
    public const NAME = 'nuevo5.home';

    /**
     * Size limit of the stored JSON text
     */
    public const MAX_BYTES = 16384;

    public const DEFAULT = ['tiles' => []];

    public const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'tiles' => [
                'type' => 'array',
                'maxItems' => 100,
                'items' => [
                    'type' => 'object',
                    'required' => ['name', 'visible'],
                    'properties' => [
                        'name' => ['type' => 'string', 'maxLength' => 64, 'pattern' => DashboardRegistry::NAME],
                        'visible' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ],
    ];
}
