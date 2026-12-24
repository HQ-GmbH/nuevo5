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

namespace Nuevo5\PluginSdk\Emotion;

use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Smallest and largest size of an element in cells of the grid; null: as large as the grid.
 */
#[PluginApi]
final class ElementLimits
{
    public function __construct(
        public readonly int $minCols = 1,
        public readonly int $minRows = 1,
        public readonly ?int $maxCols = null,
        public readonly ?int $maxRows = null,
    ) {
        if ($minCols < 1 || $minRows < 1 || ($maxCols !== null && $maxCols < $minCols) || ($maxRows !== null && $maxRows < $minRows)) {
            throw new InvalidArgumentException('The limits of an element must be at least 1, and the largest size must not be below the smallest.');
        }
    }
}
