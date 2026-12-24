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
 * Type of record that selection fields can search and show (GET /v1/entities/{type}). Services with the tag
 * "nuevo5.admin_api.entity_type" are added without a change to other files (docs/backend/shared-records.md).
 */
#[PluginApi]
interface EntityType
{
    /**
     * Name in the path, for plugins "<plugin>-<name>" in lower case.
     */
    public function name(): string;

    /**
     * Text for the user; null uses the text of the new backend ("entity.type.<type>").
     */
    public function label(string $locale): ?string;

    /**
     * One of these rights is enough; null means every signed-in user.
     *
     * @return list<array{0: string, 1: string}>|null
     */
    public function rights(): ?array;

    /**
     * @return list<'id'|'number'>
     */
    public function keys(): array;

    /**
     * Names of the filters, used as filter[<name>][eq].
     *
     * @return list<string>
     */
    public function filters(): array;

    public function search(EntityQuery $query): EntityPage;

    /**
     * @param list<int|string> $values
     *
     * @return list<EntityItem> without missing records
     */
    public function resolve(array $values, string $key): array;
}
