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

namespace Nuevo5\PluginSdk\Check;

use InvalidArgumentException;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\PluginSdk\PluginApi;

/**
 * One kind of thing a check has found, and how often.
 */
#[PluginApi]
final class PluginCheckFinding
{
    /**
     * @param string $code key of the text in PluginCheckInfo::$findings: small letters, digits, "_" and "-", at most 50
     */
    public function __construct(
        public readonly string $code,
        public readonly Severity $severity,
        public readonly int $count = 1,
    ) {
        if (preg_match('/^[a-z][a-z0-9_-]{0,49}$/D', $code) !== 1) {
            throw new InvalidArgumentException('The code of a finding must be small letters, digits, "_" and "-", at most 50 characters.');
        }
        if ($count < 1) {
            throw new InvalidArgumentException('A finding stands for at least one case; return no finding if there is none.');
        }
    }
}
