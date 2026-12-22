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
 * Values for the selection fields whose Ext JS store has only a name (tag "nuevo5.admin_api.settings_option_source",
 * docs/backend/settings.md). The code of a store is never run: a name without a source stays with the classic backend.
 */
interface SettingsOptionSource
{
    /**
     * Choices of a store, null if the source does not know it.
     *
     * @param string $store    name in lower case without prefix, e.g. "captcha" for "base.Captcha" and
     *                         "Shopware.apps.Base.store.Captcha"; other names in full
     * @param string $language locale of the user, e.g. "de_DE"
     *
     * @return list<array{0: string|int, 1: string}>|null value and label
     */
    public function choices(string $store, string $language): ?array;
}
