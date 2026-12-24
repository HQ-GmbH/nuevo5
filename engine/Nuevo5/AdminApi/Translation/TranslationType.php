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

namespace Nuevo5\AdminApi\Translation;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Kind of record whose texts can be translated per shop (service tag "nuevo5.admin_api.translation_type").
 */
#[PluginApi]
interface TranslationType
{
    /**
     * Name in the path: lower case letters, digits and hyphens. Names of plugins start with the name of the plugin.
     */
    public function name(): string;

    /**
     * Pairs of resource and privilege, one is enough. Never empty.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function readRights(): array;

    /**
     * @return list<array{0: string, 1: string}>
     */
    public function saveRights(): array;

    /**
     * Type, key and collective storage in s_core_translations.
     */
    public function storage(): TranslationStorage;

    /**
     * Name, stored key, type, maxLength and label; may depend on the record.
     *
     * @return list<TranslationField>
     */
    public function fields(int $id): array;

    /**
     * Free text field table or null.
     */
    public function attributeTable(): ?string;

    /**
     * Label and original values by API field name, null if the record does not exist.
     *
     * @return array{label: string, values: array<string, mixed>}|null
     */
    public function original(int $id): ?array;

    /**
     * Called after saving, e.g. for the HTTP cache and SEO URLs.
     */
    public function saved(int $id, int $shopId): void;
}
