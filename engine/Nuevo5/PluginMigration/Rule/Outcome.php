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

namespace Nuevo5\PluginMigration\Rule;

/**
 * Result class of a finding and of a whole plugin, as shown to operators (docs/handbuch/plugin-anpassen.md, section 5).
 */
enum Outcome: string
{
    /**
     * The code runs under nuevo5 unchanged (possibly with a deprecation).
     */
    case WORKS = 'works';

    /**
     * The tool can rewrite the code automatically.
     */
    case ADAPTABLE = 'adaptable';

    /**
     * The tool cannot rewrite the code: manual work or a new version from the vendor is needed.
     */
    case BLOCKED = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::WORKS => 'geht',
            self::ADAPTABLE => 'geht nach Anpassung',
            self::BLOCKED => 'blockiert',
        };
    }

    public function weight(): int
    {
        return match ($this) {
            self::WORKS => 0,
            self::ADAPTABLE => 1,
            self::BLOCKED => 2,
        };
    }

    /**
     * The worse of two outcomes, used to combine the findings of a plugin.
     */
    public function worst(self $other): self
    {
        return $other->weight() > $this->weight() ? $other : $this;
    }
}
