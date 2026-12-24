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

namespace Nuevo5\PluginSdk\Listing;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Further columns of the list of customers, orders or articles, see docs/plugins/listen.md. Register the class as a
 * service with the tag "nuevo5.plugin_sdk.list_column" ({@see \Nuevo5\PluginSdk\Tags::LIST_COLUMN}).
 *
 * The columns can be shown and exported, not sorted or filtered by.
 */
#[PluginApi]
interface ListColumnProvider
{
    /**
     * "customers", "orders" or "articles".
     */
    public function list(): string;

    /**
     * Pairs of resource and privilege, one of them is enough. Who has none does not see the columns.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function rights(): array;

    /**
     * Names and labels only, without reading data.
     *
     * @param string $language "de" or "en"
     *
     * @return list<ExtraColumn>
     */
    public function columns(string $language): array;

    /**
     * Values of one page of the list. Called once per page, only while one of the columns is shown: read everything with
     * one query for all ids, never call other servers. The queries are stopped after two seconds, the cells then stay
     * empty; an export stops with a message.
     *
     * The list of articles has a row for each variant, the ids are those of the articles. It is exported without a note
     * on personal data, so its columns must not contain any.
     *
     * @param list<int>    $ids      at most 500 different ones
     * @param list<string> $columns  names of the requested columns of this service
     * @param string       $language "de" or "en"
     *
     * @return array<int, array<string, string|int|float|bool|null>> values by name of the column, by id; what is missing stays empty
     */
    public function values(array $ids, array $columns, string $language): array;
}
