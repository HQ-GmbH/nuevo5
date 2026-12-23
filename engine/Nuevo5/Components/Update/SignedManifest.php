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

use SensitiveParameter;

/**
 * The file a shop fetches: the description as the exact bytes that were signed, and one or more signatures. While the
 * key changes, a release carries the signatures of the old and of the new key.
 *
 *     {"manifest": "<base64>", "signatures": [{"key": "<short name>", "signature": "<base64>"}]}
 *
 * The signed message starts with a fixed text, so that a signature made for something else never counts here.
 */
final class SignedManifest
{
    public const MAX_BYTES = 131072;

    private const CONTEXT = "nuevo5-update-v1\n";
    private const MAX_SIGNATURES = 5;

    /**
     * Returns the description only if a trusted key signed it; nothing of it is read before.
     *
     * @throws UpdateException
     */
    public static function open(string $envelope, UpdateKeys $keys): UpdateManifest
    {
        if (!self::isSupported()) {
            throw new UpdateException(UpdateException::SIGNATURE, 'The PHP extension "sodium" is missing.');
        }
        [$manifest, $signatures] = self::parse($envelope);
        foreach ($signatures as [$name, $signature]) {
            $key = $keys->find($name);
            if ($key !== null && \strlen($signature) === SODIUM_CRYPTO_SIGN_BYTES
                && sodium_crypto_sign_verify_detached($signature, self::CONTEXT . $manifest, $key)
            ) {
                return UpdateManifest::fromJson($manifest);
            }
        }

        throw new UpdateException(UpdateException::SIGNATURE, 'The description has no valid signature of a trusted key.');
    }

    public static function isSupported(): bool
    {
        return \function_exists('sodium_crypto_sign_verify_detached');
    }

    /**
     * Only for the tool of the release (build/update) and tests: a shop never has a secret key.
     *
     * @param non-empty-string                  $secretKey
     * @param list<array{0: string, 1: string}> $signatures existing signatures of other keys
     */
    public static function create(string $manifest, #[SensitiveParameter] string $secretKey, array $signatures = []): string
    {
        $name = UpdateKeys::name(sodium_crypto_sign_publickey_from_secretkey($secretKey));
        $signatures = array_values(array_filter($signatures, static fn (array $signature): bool => $signature[0] !== $name));
        $signatures[] = [$name, sodium_crypto_sign_detached(self::CONTEXT . $manifest, $secretKey)];

        return json_encode([
            'manifest' => base64_encode($manifest),
            'signatures' => array_map(static fn (array $signature): array => ['key' => $signature[0], 'signature' => base64_encode($signature[1])], $signatures),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Splits the file without checking anything: do not use the description of it.
     *
     * @throws UpdateException
     *
     * @return array{0: string, 1: list<array{0: string, 1: string}>} bytes of the description, pairs of key name and signature
     */
    public static function parse(string $envelope): array
    {
        $data = \strlen($envelope) <= self::MAX_BYTES ? json_decode($envelope, true, 8) : null;
        $manifest = \is_array($data) && \is_string($data['manifest'] ?? null) ? base64_decode($data['manifest'], true) : false;
        $list = \is_array($data) ? ($data['signatures'] ?? null) : null;
        if ($manifest === false || $manifest === '' || !\is_array($list) || \count($list) > self::MAX_SIGNATURES) {
            throw new UpdateException(UpdateException::SIGNATURE, 'The answer is not a signed description.');
        }
        $signatures = [];
        foreach ($list as $entry) {
            $signature = \is_array($entry) && \is_string($entry['signature'] ?? null) ? base64_decode($entry['signature'], true) : false;
            if (\is_string($signature) && \is_string($entry['key'] ?? null)) {
                $signatures[] = [$entry['key'], $signature];
            }
        }

        return [$manifest, $signatures];
    }
}
