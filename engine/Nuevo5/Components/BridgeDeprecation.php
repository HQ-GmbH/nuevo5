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

namespace Nuevo5\Components;

use Doctrine\Deprecations\Deprecation;

/**
 * Reports the use of a compatibility bridge of nuevo5 as a deprecation of the package "nuevo5/nuevo5"
 * (doctrine/deprecations).
 *
 * doctrine/deprecations reports each link only once per request unless deduplication is switched off. Every bridge
 * therefore gets its own identifier, appended to the link of the documentation as fragment, so that the use of one
 * bridge does not hide the use of another. Meant for the bridges of the core, not for plugins.
 */
final class BridgeDeprecation
{
    public const DOCUMENTATION = 'https://github.com/HQ-GmbH/nuevo5/blob/main/docs/handbuch/STICHPUNKTE.md';

    private function __construct()
    {
    }

    public static function trigger(string $bridge, string $message, mixed ...$args): void
    {
        Deprecation::trigger('nuevo5/nuevo5', self::DOCUMENTATION . '#' . $bridge, $message, ...$args);
    }
}
