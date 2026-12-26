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

namespace Nuevo5\Components\Config\Secret;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * Key for stored secrets: 32 random bytes. The id is derived from the key, so that a value names the key it needs and a
 * wrong key is noticed without trying it.
 */
final class SecretKey
{
    public const BYTES = 32;

    public readonly string $id;

    public function __construct(#[SensitiveParameter] private readonly string $bytes)
    {
        if (\strlen($bytes) !== self::BYTES) {
            throw new InvalidArgumentException('A key for stored secrets has 32 bytes.');
        }
        $this->id = substr(hash_hmac('sha256', 'nuevo5 key id', $bytes), 0, 12);
    }

    /**
     * Neither var_dump() nor an error message shows the key.
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['id' => $this->id];
    }

    public static function generate(): self
    {
        return new self(random_bytes(self::BYTES));
    }

    /**
     * Null if the text is no key.
     */
    public static function fromText(#[SensitiveParameter] mixed $text): ?self
    {
        $bytes = \is_string($text) ? base64_decode(trim($text), true) : false;

        return $bytes !== false && \strlen($bytes) === self::BYTES ? new self($bytes) : null;
    }

    public function toText(): string
    {
        return base64_encode($this->bytes);
    }

    /**
     * Key for one use; the key itself never encrypts anything.
     */
    public function derive(string $use): string
    {
        return hash_hkdf('sha256', $this->bytes, self::BYTES, $use);
    }
}
