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

namespace Nuevo5\AdminApi\Performance;

/**
 * Settings of the server that make the shop faster, as in the classic performance module.
 */
final class SystemChecks
{
    public const OK = 'ok';
    public const WARNING = 'warning';
    public const ERROR = 'error';

    /**
     * Below the first version the shop does not run, from the second one it is recommended
     */
    private const PHP_MINIMUM = 80300;
    private const PHP_RECOMMENDED = 80400;

    /**
     * @return list<array{name: string, status: string, value: string|null}>
     */
    public function all(): array
    {
        return [
            ['name' => 'php', 'status' => self::phpStatus(\PHP_VERSION_ID), 'value' => \PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION . '.' . \PHP_RELEASE_VERSION],
            $this->extension('opcache', 'Zend OPcache', 'opcache.enable'),
            $this->extension('apcu', 'apcu', 'apc.enabled'),
        ];
    }

    public static function phpStatus(int $version): string
    {
        return $version >= self::PHP_RECOMMENDED ? self::OK : ($version >= self::PHP_MINIMUM ? self::WARNING : self::ERROR);
    }

    /**
     * @return array{name: string, status: string, value: string|null}
     */
    private function extension(string $name, string $extension, string $setting): array
    {
        $enabled = \extension_loaded($extension) && filter_var(\ini_get($setting), \FILTER_VALIDATE_BOOLEAN);
        $version = $enabled ? phpversion($extension) : false;

        return ['name' => $name, 'status' => $enabled ? self::OK : self::ERROR, 'value' => $version === false ? null : $version];
    }
}
