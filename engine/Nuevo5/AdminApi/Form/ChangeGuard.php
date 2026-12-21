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

namespace Nuevo5\AdminApi\Form;

use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Protection against overwriting the change of another user: the client sends back the "changed" of its last read.
 * Tables without a time of change use a fingerprint of the stored values. To the client the value is opaque.
 */
final class ChangeGuard
{
    /**
     * Fingerprint of the stored row for tables without a change time: the editable columns with their assignments,
     * without counters, automatically maintained values and passwords.
     *
     * @param array<array-key, mixed> $row
     */
    public static function fingerprint(array $row): string
    {
        return 'h:' . substr(hash('sha256', json_encode(self::sorted($row), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 16);
    }

    /**
     * Checks "changed" and "force" and returns the body without both. No conflict if $stored is null.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    public static function check(?string $stored, array $body, string $detail = 'The record was changed in the meantime.'): array
    {
        if (!\array_key_exists('changed', $body) || ($body['changed'] !== null && !\is_string($body['changed']))) {
            throw ProblemException::badRequest('"changed" is required: the value of the last read, or null.');
        }
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        if (!$force && $stored !== null && $stored !== $body['changed']) {
            throw new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => 'changed', 'changed' => $stored]);
        }
        unset($body['changed'], $body['force']);

        return $body;
    }

    /**
     * Objects sorted by key on every level; the order of lists is part of the value.
     */
    private static function sorted(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, \SORT_STRING);
        }

        return array_map(self::sorted(...), $value);
    }
}
