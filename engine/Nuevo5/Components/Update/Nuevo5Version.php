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

namespace Nuevo5\Components\Update;

/**
 * Version of nuevo5, set when a release is built (docs/RELEASE-CHECKLISTE.md). It is not the version plugins check:
 * that one stays in Shopware\Kernel. A development version keeps the placeholder and cannot be updated.
 */
final class Nuevo5Version
{
    public const VERSION = '___NUEVO5_VERSION___';

    private const PATTERN = '/^(?:0|[1-9]\d{0,4})(?:\.(?:0|[1-9]\d{0,4})){1,3}(?:-(?:alpha|beta|rc)\.?\d{1,4})?$/D';

    public static function isValid(string $version): bool
    {
        return preg_match(self::PATTERN, $version) === 1;
    }

    /**
     * Installed version, null for a development version.
     */
    public static function installed(string $version = self::VERSION): ?string
    {
        return self::isValid($version) ? $version : null;
    }
}
