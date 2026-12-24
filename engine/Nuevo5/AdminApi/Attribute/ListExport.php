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

namespace Nuevo5\AdminApi\Attribute;

use Attribute;
use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Allows exporting a list of the Admin API as CSV or XLSX (docs/backend/list-exports.md). Stands next to
 * {@see AdminRoute} on the method that answers the list with a {@see \Nuevo5\AdminApi\Listing\ListDefinition};
 * nothing else is needed: the export calls the same method, so filters, search, sort and fields are those of the list.
 *
 * Every list says whether its rows hold personal data; exports of such lists are written to the backend log.
 */
#[PluginApi]
#[Attribute(Attribute::TARGET_METHOD)]
final class ListExport
{
    /**
     * @param string      $fileName     beginning of the file name, e.g. "kunden" for "kunden-2026-12-21.csv"
     * @param bool        $personalData rows hold data of persons (names, addresses, e-mail addresses, orders)
     * @param string|null $acl          privilege needed for the export in addition to that of the list; may contain a
     *                                  placeholder of the path, e.g. "custom{name}:read", filled in lower case
     */
    public function __construct(
        public readonly string $fileName,
        public readonly bool $personalData,
        public readonly ?string $acl = null,
    ) {
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $fileName) !== 1 || \strlen($fileName) > 60) {
            throw new InvalidArgumentException(\sprintf('List export "%s": the file name may contain a-z, 0-9 and "-" only.', $fileName));
        }
        if ($acl !== null && preg_match('/^(?:[a-z0-9_]+|\{[a-zA-Z]+\})+:[a-zA-Z0-9_]+$/D', $acl) !== 1) {
            throw new InvalidArgumentException(\sprintf('List export "%s": acl must be "resource:privilege".', $fileName));
        }
    }
}
