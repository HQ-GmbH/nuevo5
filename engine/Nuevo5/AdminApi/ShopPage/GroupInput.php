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

namespace Nuevo5\AdminApi\ShopPage;

/**
 * Checks the fields of a page group (docs/admin-api/shop-pages.md). Stored values are always accepted again.
 */
final class GroupInput
{
    /**
     * Pages list the keys of their groups in one column of 255 characters
     */
    private const MAX_KEY = 100;

    /**
     * @param array<string, mixed>       $body    without "changed" and "force"
     * @param array<string, mixed>|null  $stored  group from {@see PageGroups::all()}, null for a new one
     * @param list<array<string, mixed>> $groups  all groups
     * @param list<int>                  $shopIds all shops
     *
     * @return array{values: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body, ?array $stored, array $groups, array $shopIds): array
    {
        $values = [];
        $errors = [];
        foreach ($body as $name => $value) {
            $name = (string) $name;
            if (\in_array($name, ['name', 'key'], true) && \is_string($value)) {
                $value = trim($value);
            }
            $error = $stored !== null && \array_key_exists($name, $stored) && $value === $stored[$name] ? null : match ($name) {
                'name' => self::nameError($value, $stored, $groups),
                'key' => self::keyError($value, $stored, $groups),
                'active' => \is_bool($value) ? null : 'type',
                'mappingId' => self::mappingError($value, $stored, $groups),
                'shopIds' => self::shopsError($value, $shopIds),
                default => 'unknown',
            };
            if ($error === null && !\in_array($name, ['name', 'key', 'active', 'mappingId', 'shopIds'], true)) {
                $error = 'readOnly';
            }
            if ($error !== null) {
                $errors[] = ['field' => $name, 'code' => $error];
                continue;
            }
            $values[$name] = \is_array($value) ? array_values(array_unique($value)) : $value;
        }
        if ($stored === null) {
            foreach (['name', 'key'] as $name) {
                if (!\array_key_exists($name, $body)) {
                    $errors[] = ['field' => $name, 'code' => 'required'];
                }
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * @param array<string, mixed>|null  $stored
     * @param list<array<string, mixed>> $groups
     */
    private static function nameError(mixed $value, ?array $stored, array $groups): ?string
    {
        return match (true) {
            !\is_string($value) => 'type',
            $value === '' => 'required',
            mb_strlen($value) > 255 => 'length',
            self::isTaken('name', $value, $stored, $groups) => 'taken',
            default => null,
        };
    }

    /**
     * Templates read the group as {$sMenu.key} or {$sMenu['my-key']}, so only letters, digits, "_" and "-".
     *
     * @param array<string, mixed>|null  $stored
     * @param list<array<string, mixed>> $groups
     */
    private static function keyError(mixed $value, ?array $stored, array $groups): ?string
    {
        return match (true) {
            !\is_string($value) => 'type',
            ($stored['protected'] ?? false) === true => 'readOnly',
            $value === '' => 'required',
            \strlen($value) > self::MAX_KEY => 'length',
            preg_match('/^[A-Za-z0-9_-]+$/D', $value) !== 1 => 'invalid',
            self::isTaken('key', $value, $stored, $groups) => 'taken',
            default => null,
        };
    }

    /**
     * The shop follows a replacement one step only.
     *
     * @param array<string, mixed>|null  $stored
     * @param list<array<string, mixed>> $groups
     */
    private static function mappingError(mixed $value, ?array $stored, array $groups): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!\is_int($value)) {
            return 'type';
        }
        $id = $stored['id'] ?? null;
        $target = array_column($groups, null, 'id')[$value] ?? null;

        return match (true) {
            $target === null => 'not_found',
            $value === $id, $target['mappingId'] !== null => 'invalid',
            $id !== null && \in_array($id, array_column($groups, 'mappingId'), true) => 'invalid',
            default => null,
        };
    }

    /**
     * @param list<int> $shopIds
     */
    private static function shopsError(mixed $value, array $shopIds): ?string
    {
        if (!\is_array($value) || !array_is_list($value) || array_filter($value, static fn (mixed $id): bool => !\is_int($id)) !== []) {
            return 'type';
        }

        return array_diff($value, $shopIds) !== [] ? 'not_found' : null;
    }

    /**
     * Upper and lower case count as the same, as in the database.
     *
     * @param array<string, mixed>|null  $stored
     * @param list<array<string, mixed>> $groups
     */
    private static function isTaken(string $field, string $value, ?array $stored, array $groups): bool
    {
        foreach ($groups as $group) {
            if ($group['id'] !== ($stored['id'] ?? null) && mb_strtolower((string) $group[$field]) === mb_strtolower($value)) {
                return true;
            }
        }

        return false;
    }
}
