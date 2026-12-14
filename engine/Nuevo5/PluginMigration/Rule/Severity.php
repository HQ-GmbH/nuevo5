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
 * How serious a finding is at runtime.
 */
enum Severity: string
{
    /**
     * Runs unchanged, e.g. through a compatibility bridge of the core; only a deprecation or a note.
     */
    case INFO = 'info';

    /**
     * Runs, but behaves differently or stops working in a later version.
     */
    case WARNING = 'warning';

    /**
     * Fails at runtime (fatal error, exception) or is not loaded at all.
     */
    case ERROR = 'error';

    public function label(): string
    {
        return match ($this) {
            self::INFO => 'Hinweis',
            self::WARNING => 'Warnung',
            self::ERROR => 'Fehler',
        };
    }

    public function weight(): int
    {
        return match ($this) {
            self::INFO => 0,
            self::WARNING => 1,
            self::ERROR => 2,
        };
    }
}
