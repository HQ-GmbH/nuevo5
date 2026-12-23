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

namespace Nuevo5\PluginSdk\Internal;

use InvalidArgumentException;
use Nuevo5\PluginSdk\SdkVersion;

/**
 * Tells whether a plugin fits the SDK of this shop. Plugins do not need it: they only name their versions in
 * Resources/admin/extension.json.
 */
final class SdkStatus
{
    /**
     * The plugin fits
     */
    public const OK = 'ok';
    /**
     * The plugin needs a newer version of nuevo5
     */
    public const TOO_OLD = 'sdk_too_old';
    /**
     * The plugin was made for an older major version
     */
    public const TOO_NEW = 'sdk_too_new';

    /**
     * Compares the versions a plugin names with the version of this shop.
     *
     * @param string|list<string> $versions "sdk" of extension.json
     *
     * @throws InvalidArgumentException if the versions are not written as "major.minor"
     *
     * @return self::OK|self::TOO_OLD|self::TOO_NEW
     */
    public static function of(string|array $versions): string
    {
        if ($versions === []) {
            throw new InvalidArgumentException('At least one SDK version is needed.');
        }
        $status = self::TOO_NEW;
        foreach ((array) $versions as $version) {
            if (preg_match('/^([1-9]\d{0,3}|0)\.(0|[1-9]\d{0,3})$/D', $version, $parts) !== 1) {
                throw new InvalidArgumentException('An SDK version consists of a major and a minor version, for example "1.0".');
            }
            $major = (int) $parts[1];
            $minor = (int) $parts[2];
            if ($major === SdkVersion::MAJOR && $minor <= SdkVersion::MINOR) {
                return self::OK;
            }
            if ($major >= SdkVersion::MAJOR) {
                // An update of nuevo5 helps, so this is the more useful answer if the plugin names several versions
                $status = self::TOO_OLD;
            }
        }

        return $status;
    }
}
