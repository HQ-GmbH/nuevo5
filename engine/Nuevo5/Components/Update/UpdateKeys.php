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
 * Public keys (Ed25519) this version trusts. They are part of the code on purpose: whoever can change the settings or
 * the server with the packages must not be able to choose another key. As long as both are empty, nothing can be
 * installed.
 *
 * There are always two: the main key signs the releases, the backup key is trusted from the beginning. If the main key is
 * lost or known to others, the next release is signed with the backup key, and every shop accepts it. How to create, keep
 * and change the keys: build/update/README.md.
 */
final class UpdateKeys
{
    /**
     * Main key, base64 of the 32 bytes.
     */
    public const CURRENT = '';

    /**
     * Backup key; the next main key.
     */
    public const NEXT = '';

    private const BYTES = 32;

    /**
     * @var array<string, non-empty-string> keyed by the short name of the key
     */
    private readonly array $keys;

    /**
     * @param list<string> $keys
     */
    public function __construct(array $keys = [self::CURRENT, self::NEXT])
    {
        $valid = [];
        foreach ($keys as $key) {
            $bytes = base64_decode($key, true);
            if (\is_string($bytes) && \strlen($bytes) === self::BYTES) {
                $valid[self::name($bytes)] = $bytes;
            }
        }
        $this->keys = $valid;
    }

    /**
     * Short name of a public key, so that a description can say which key signed it.
     */
    public static function name(string $publicKey): string
    {
        return substr(hash('sha256', $publicKey), 0, 16);
    }

    public function isEmpty(): bool
    {
        return $this->keys === [];
    }

    /**
     * @return non-empty-string|null
     */
    public function find(string $name): ?string
    {
        return $this->keys[$name] ?? null;
    }
}
