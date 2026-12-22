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

namespace Shopware\Recovery\Update;

/**
 * Updates started from the new backend: only the browser that started the update may use the updater. The backend writes
 * the hash of a random code into files/update/update.json and sends the code once by POST; it is kept in a cookie. The
 * console (php recovery/update/index.php) needs no code, so an update can always be finished there.
 */
final class AccessGuard
{
    public const FIELD = 'accessCode';
    public const COOKIE = 'nuevo5_update';

    private readonly ?string $hash;

    /**
     * @param array<string, mixed> $updateConfig content of files/update/update.json
     */
    public function __construct(array $updateConfig)
    {
        $hash = $updateConfig['accessHash'] ?? null;
        // A damaged value must not open the updater
        $this->hash = $hash === null ? null : (\is_string($hash) ? $hash : '');
    }

    /**
     * Updates that were prepared in another way have no code.
     */
    public function isActive(): bool
    {
        return $this->hash !== null;
    }

    public function isAllowed(mixed $code): bool
    {
        return $this->hash === null || (\is_string($code) && $code !== '' && hash_equals($this->hash, hash('sha256', $code)));
    }

    /**
     * Page of the shop to go to after the update, null for the classic backend.
     *
     * @param array<string, mixed> $updateConfig
     */
    public static function returnPath(array $updateConfig): ?string
    {
        $path = $updateConfig['returnPath'] ?? null;

        return \is_string($path) && preg_match('#^[a-z0-9][a-z0-9-]*(?:/[a-z0-9][a-z0-9-]*)*$#D', $path) === 1 ? $path : null;
    }
}
