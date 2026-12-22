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

namespace Nuevo5\AdminApi\Plugin\Extension;

/**
 * Extension point: a source of licence states, e.g. a plugin of a vendor. nuevo5 contains no implementation.
 *
 * Services with the tag "nuevo5.plugin_licence_provider" are asked in the order of their priority; the first answer
 * counts. The page of the plugin waits for the answer, so read it from local data and refresh it in a cron job.
 */
interface PluginLicenceProvider
{
    /**
     * Null if this provider does not know the plugin.
     */
    public function licence(string $pluginName): ?PluginLicence;
}
