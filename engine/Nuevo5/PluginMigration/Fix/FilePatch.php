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
 * Changed content of one file of a plugin.
 */
final class FilePatch
{
    /**
     * @param string       $file  path relative to the plugin root
     * @param list<string> $rules identifiers of the rules whose fixers changed the file
     */
    public function __construct(
        public readonly string $file,
        public readonly string $before,
        public readonly string $after,
        public readonly array $rules,
    ) {
    }

    public function diff(): string
    {
        return UnifiedDiff::create($this->before, $this->after, 'a/' . $this->file, 'b/' . $this->file);
    }
}
