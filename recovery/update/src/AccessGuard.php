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

use SensitiveParameter;

/**
 * Updates started from the new backend: only the browser that started the update may use the updater. The backend writes
 * the hash of a random code into files/update/update.json and sends the code once by POST; it is kept in a cookie. The
 * console (php recovery/update/index.php) needs no code, so an update can always be finished there.
 */
final class AccessGuard
{
    public const FIELD = 'accessCode';
    public const COOKIE = 'nuevo5_update';

    /**
     * @var list<string> SHA-256 of the codes that are accepted
     */
    private readonly array $hashes;

    /**
     * @param array<string, mixed> $updateConfig content of files/update/update.json, empty for a manual update
     * @param string|null          $fileCode     code of the file on the server (AccessCodeFile)
     */
    public function __construct(array $updateConfig, #[SensitiveParameter] ?string $fileCode = null)
    {
        $hash = $updateConfig['accessHash'] ?? null;
        $this->hashes = array_values(array_filter([
            \is_string($hash) ? $hash : '',
            $fileCode !== null && $fileCode !== '' ? hash('sha256', $fileCode) : '',
        ]));
    }

    /**
     * Without any code nobody is let in; the update then goes on on the console.
     */
    public function isAllowed(#[SensitiveParameter] mixed $code): bool
    {
        if (!\is_string($code) || $code === '') {
            return false;
        }
        $isAllowed = false;
        foreach ($this->hashes as $hash) {
            $isAllowed = hash_equals($hash, hash('sha256', $code)) || $isAllowed;
        }

        return $isAllowed;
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
