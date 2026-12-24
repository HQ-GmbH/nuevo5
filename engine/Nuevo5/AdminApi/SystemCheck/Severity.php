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

namespace Nuevo5\AdminApi\SystemCheck;

use Nuevo5\PluginSdk\PluginApi;

/**
 * How serious a result is. "unknown" means that something could not be checked: it never counts as fine.
 */
#[PluginApi]
enum Severity: string
{
    case Ok = 'ok';
    case Hint = 'hint';
    case Unknown = 'unknown';
    case Warning = 'warning';
    case Error = 'error';

    /**
     * The more serious one of both.
     */
    public function max(self $other): self
    {
        return $other->rank() > $this->rank() ? $other : $this;
    }

    public function rank(): int
    {
        return match ($this) {
            self::Ok => 0,
            self::Hint => 1,
            self::Unknown => 2,
            self::Warning => 3,
            self::Error => 4,
        };
    }
}
