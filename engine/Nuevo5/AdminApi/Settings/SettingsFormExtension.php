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

namespace Nuevo5\AdminApi\Settings;

/**
 * Describes forms of the settings (tag "nuevo5.admin_api.settings_form", docs/backend/settings.md): groups, plain
 * texts, conditions between fields. Several extensions of one form are merged in the order of their priority.
 */
interface SettingsFormExtension
{
    /**
     * @param string $form     name of the form (s_core_config_forms.name)
     * @param string $language locale of the user, e.g. "de_DE"
     */
    public function describe(string $form, string $language): ?FormDescription;
}
