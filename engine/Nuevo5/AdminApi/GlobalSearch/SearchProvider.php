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

namespace Nuevo5\AdminApi\GlobalSearch;

use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Group of hits of the global search (docs/backend/dashboard.md). Tag "nuevo5.admin_api.search_provider"; plugins
 * register their pages, functions and records in the same way and return {@see SearchHit}::toArray() for each hit.
 *
 * The pages of the menu are not searched here: the user interface knows them already.
 *
 * @phpstan-import-type Rights from RegisteredRights
 */
#[PluginApi]
interface SearchProvider
{
    /**
     * Unique name, lower case letters, digits and hyphens; plugins put their name in front.
     */
    public function name(): string;

    /**
     * One of these rights is needed; without it the group is not searched.
     *
     * @return Rights
     */
    public function rights(): array;

    /**
     * Fast and with a limit: the search runs while the user types.
     *
     * @param string $term     trimmed, at least two characters
     * @param string $language "de" or "en"
     *
     * @return list<array<string, mixed>> at most $limit hits, the best first
     */
    public function search(string $term, int $limit, AdminApiContext $context, string $language): array;
}
