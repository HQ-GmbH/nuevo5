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

namespace Nuevo5\AdminApi\UserSettings;

/**
 * Declares settings of GET and PUT /v1/user-settings/{name}. A service with the tag "nuevo5.admin_api.user_settings"
 * adds its settings; nothing else is needed (docs/backend/user-settings.md).
 */
interface UserSettingProviderInterface
{
    /**
     * @return list<UserSetting>
     */
    public function getUserSettings(): array;
}
