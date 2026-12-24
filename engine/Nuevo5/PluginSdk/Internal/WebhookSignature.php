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
use SensitiveParameter;

/**
 * Signature of webhooks in both directions, the open format "Standard Webhooks": HMAC-SHA256 over
 * "<webhook-id>.<webhook-timestamp>.<body>", in the header as "v1,<Base64>". Several signatures are separated by spaces,
 * so that the old and the new secret are valid for a while.
 *
 * Receivers get the same check as a single file under the MIT license: plugin-sdk/webhook/WebhookSignature.php.
 */
final class WebhookSignature
{
    public const HEADER_ID = 'webhook-id';

    public const HEADER_TIME = 'webhook-timestamp';

    public const HEADER_SIGNATURE = 'webhook-signature';

    public const PREFIX = 'whsec_';

    private const VERSION = 'v1,';

    /**
     * A header with more signatures is refused, each one costs a calculation.
     */
    private const MAX_SIGNATURES = 10;

    public static function newSecret(): string
    {
        return self::PREFIX . base64_encode(random_bytes(32));
    }

    /**
     * @param list<string> $secrets
     */
    public static function sign(string $id, int $timestamp, string $body, #[SensitiveParameter] array $secrets): string
    {
        return implode(' ', array_map(
            static fn (string $secret): string => self::VERSION . base64_encode(self::hash($id, (string) $timestamp, $body, $secret)),
            $secrets
        ));
    }

    /**
     * Takes the same time for every wrong signature.
     */
    public static function isValid(string $id, string $timestamp, string $body, string $header, #[SensitiveParameter] string $secret): bool
    {
        $signatures = explode(' ', $header);
        if (\count($signatures) > self::MAX_SIGNATURES) {
            return false;
        }
        $expected = self::VERSION . base64_encode(self::hash($id, $timestamp, $body, $secret));
        $valid = false;
        foreach ($signatures as $signature) {
            $valid = hash_equals($expected, $signature) || $valid;
        }

        return $valid;
    }

    private static function hash(string $id, string $timestamp, string $body, #[SensitiveParameter] string $secret): string
    {
        $key = str_starts_with($secret, self::PREFIX) ? base64_decode(substr($secret, \strlen(self::PREFIX)), true) : false;
        if ($key === false || \strlen($key) < 16) {
            throw new InvalidArgumentException('A secret of a webhook is not usable.');
        }

        return hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $key, true);
    }
}
