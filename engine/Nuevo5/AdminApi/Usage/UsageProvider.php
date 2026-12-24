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

namespace Nuevo5\AdminApi\Usage;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Finds the records that use records of a type (service tag "nuevo5.admin_api.usage_provider"). Several providers
 * for the same type are combined, so a plugin reports that it uses e.g. a manufacturer. Plugins repeat the type in the
 * attribute "record-type" of the tag: the shop needs it if it cannot create the service, see {@see MissingUsageProviders}.
 */
#[PluginApi]
interface UsageProvider
{
    /**
     * Type of the used record, e.g. "manufacturer". It needs an entity type of the same name.
     */
    public function recordType(): string;

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<Usage>> by id; only records in use
     */
    public function usages(array $ids): array;
}
