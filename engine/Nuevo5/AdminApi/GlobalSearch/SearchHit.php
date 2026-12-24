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

use Nuevo5\AdminApi\Dashboard\BackendLink;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Hit of a plugin in the global search, e.g. a page or a function that is not in the menu.
 */
#[PluginApi]
final class SearchHit
{
    /**
     * @param string      $label e.g. "Synonyme pflegen"
     * @param string|null $place where it is, e.g. "HQ Enterprise Suche"
     */
    public function __construct(
        private readonly string $label,
        private readonly BackendLink $link,
        private readonly ?string $place = null,
    ) {
    }

    /**
     * @return array{label: string, place: string|null, link: array<string, mixed>}
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'place' => $this->place, 'link' => $this->link->toArray()];
    }
}
