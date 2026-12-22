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
 * Special logic for saving single settings (tag "nuevo5.admin_api.settings_save_handler", docs/backend/settings.md).
 */
interface SettingsSaveHandler
{
    public function supports(string $form, string $element): bool;

    /**
     * Brings a checked value into the form that is stored.
     */
    public function prepare(string $element, mixed $value): mixed;

    /**
     * Runs in the transaction of the saving, before the events.
     */
    public function save(string $element, int $shopId, mixed $value): void;
}
