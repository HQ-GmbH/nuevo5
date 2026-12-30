<?php

declare(strict_types=1);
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

namespace Shopware\Tests\Unit\Components\Config\Secret;

/**
 * Stream wrapper that only tells rights, owner and group: a test cannot create files of other users.
 */
class OwnedFiles
{
    private const SOMEBODY_ELSE = 4000000;

    /**
     * @var array<string, array{0: int, 1: bool, 2: bool}> path => rights, owned by this user, group of this user
     */
    public static array $files = [];

    /**
     * @var resource|null
     */
    public $context;

    /**
     * @return array<string, int>|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        $name = substr($path, \strlen('n5owned://shop/'));
        if (!isset(self::$files[$name])) {
            return false;
        }
        [$rights, $isOwner, $isGroup] = self::$files[$name];

        return [
            'mode' => ($name === 'config.php' ? 0100000 : 0040000) | $rights,
            'uid' => $isOwner ? posix_geteuid() : self::SOMEBODY_ELSE,
            'gid' => $isGroup ? posix_getegid() : self::SOMEBODY_ELSE,
            'size' => 0,
        ];
    }

    public function dir_opendir(string $path, int $options): bool
    {
        return true;
    }

    public function dir_readdir(): false
    {
        return false;
    }

    public function dir_closedir(): bool
    {
        return true;
    }
}
