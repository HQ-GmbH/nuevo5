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

namespace Nuevo5\PluginMigration\Fix;

/**
 * What a fixer may need to know about the whole plugin, collected before the files are changed.
 */
final class FixContext
{
    /**
     * @param array<string, true> $declaredMethods lower-case names of all methods declared in the plugin
     */
    public function __construct(
        public readonly array $declaredMethods = [],
        public readonly string $pluginName = '',
        public readonly ?string $pluginVersion = null,
    ) {
    }

    public function declaresMethod(string $name): bool
    {
        return isset($this->declaredMethods[strtolower($name)]);
    }
}
