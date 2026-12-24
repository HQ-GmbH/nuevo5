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

namespace Nuevo5\AdminApi\Dashboard;

use Nuevo5\PluginSdk\PluginApi;

/**
 * How a tile appears before its data are loaded.
 */
#[PluginApi]
final class TileInfo
{
    /**
     * @param int         $position order of the default selection, ascending; plugins use 100 and more
     * @param bool        $visible  part of the start page until the user chooses
     * @param bool        $wide     two columns instead of one
     * @param string|null $label    heading; null only for tiles of nuevo5, whose texts are in the user interface
     * @param string|null $hint     one sentence for the page "Startseite anpassen"
     */
    public function __construct(
        public readonly int $position,
        public readonly bool $visible = true,
        public readonly bool $wide = false,
        public readonly ?string $label = null,
        public readonly ?string $hint = null,
    ) {
    }
}
