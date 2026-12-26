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

namespace Nuevo5\Components\Config\Secret;

/**
 * State of the encrypted values in the tables of one plugin, or what a conversion did there. Contains no values.
 */
final class PluginSecretResult
{
    /**
     * @param int          $sealed     encrypted with the current key
     * @param int          $old        encrypted with an older key that is still there
     * @param int          $plain      not encrypted
     * @param list<string> $unreadable places nobody can decrypt now, at most MAX_PLACES
     * @param int          $lost       number of all these places
     * @param list<string> $missing    ids of keys these values need
     * @param int          $changed    changed by this conversion
     * @param string|null  $failure    the plugin failed: kind and place of the error
     */
    public function __construct(
        public readonly string $plugin,
        public readonly int $sealed = 0,
        public readonly int $old = 0,
        public readonly int $plain = 0,
        public readonly array $unreadable = [],
        public readonly int $lost = 0,
        public readonly array $missing = [],
        public readonly int $changed = 0,
        public readonly ?string $failure = null,
    ) {
    }
}
