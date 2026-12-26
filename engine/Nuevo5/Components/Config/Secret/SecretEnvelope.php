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

use RuntimeException;
use SensitiveParameter;

/**
 * An encrypted value as text: "nuevo5-secret:1:<id of the key>:<context>:<Base64 of nonce, tag and data>".
 *
 * AES-256-GCM of OpenSSL, which every shop needs anyway: a value can be read on each server the shop is moved to. The
 * context names the place the value is stored in; it is authenticated, so that a value is only valid in its place.
 */
final class SecretEnvelope
{
    public const PREFIX = 'nuevo5-secret:';

    private const VERSION = '1';

    private const CIPHER = 'aes-256-gcm';

    private const USE = 'nuevo5 stored secrets 1';

    private const NONCE = 12;

    private const TAG = 16;

    private const PATTERN = '~^nuevo5-secret:1:([0-9a-f]{12}):([A-Za-z0-9._-]{1,100}):([A-Za-z0-9+/]+={0,2})$~D';

    private function __construct(
        public readonly string $keyId,
        public readonly string $context,
        private readonly string $data,
    ) {
    }

    /**
     * Whether the value is meant to be an envelope; it may still be damaged.
     */
    public static function isEnvelope(mixed $value): bool
    {
        return \is_string($value) && str_starts_with($value, self::PREFIX);
    }

    /**
     * Null if the text is damaged.
     */
    public static function parse(string $text): ?self
    {
        if (preg_match(self::PATTERN, $text, $match) !== 1) {
            return null;
        }
        $data = base64_decode($match[3], true);

        return $data !== false && \strlen($data) > self::NONCE + self::TAG ? new self($match[1], $match[2], $data) : null;
    }

    public static function seal(#[SensitiveParameter] string $plain, string $context, SecretKey $key): string
    {
        $nonce = random_bytes(self::NONCE);
        $tag = '';
        $data = openssl_encrypt($plain, self::CIPHER, $key->derive(self::USE), \OPENSSL_RAW_DATA, $nonce, $tag, self::authenticated($key->id, $context), self::TAG);
        if ($data === false) {
            throw new RuntimeException('A secret could not be encrypted.');
        }

        return self::PREFIX . self::VERSION . ':' . $key->id . ':' . $context . ':' . base64_encode($nonce . $tag . $data);
    }

    /**
     * Null if the key or the data do not match.
     */
    public function open(SecretKey $key): ?string
    {
        $plain = openssl_decrypt(
            substr($this->data, self::NONCE + self::TAG),
            self::CIPHER,
            $key->derive(self::USE),
            \OPENSSL_RAW_DATA,
            substr($this->data, 0, self::NONCE),
            substr($this->data, self::NONCE, self::TAG),
            self::authenticated($this->keyId, $this->context)
        );

        return $plain === false ? null : $plain;
    }

    private static function authenticated(string $keyId, string $context): string
    {
        return self::VERSION . ':' . $keyId . ':' . $context;
    }
}
