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

namespace Nuevo5\AdminApi\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Reads single query parameters of the shared routes; values that do not fit are answered with 400.
 */
final class QueryValue
{
    public static function int(Request $request, string $name, int $default, int $min, int $max): int
    {
        $value = $request->query->all()[$name] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!\is_string($value) || preg_match('/^-?\d{1,10}$/D', $value) !== 1 || (int) $value < $min || (int) $value > $max) {
            throw ProblemException::badRequest(sprintf('"%s" must be a whole number from %d to %d.', $name, $min, $max));
        }

        return (int) $value;
    }

    /**
     * Trimmed text, null if the parameter is missing or empty.
     */
    public static function text(Request $request, string $name, int $maxLength): ?string
    {
        $value = $request->query->all()[$name] ?? null;
        if ($value === null) {
            return null;
        }
        if (!\is_string($value) || mb_strlen($value) > $maxLength) {
            throw ProblemException::badRequest(sprintf('"%s" must be text of at most %d characters.', $name, $maxLength));
        }
        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    /**
     * 1 or 0; null if the parameter is missing.
     */
    public static function flag(Request $request, string $name): ?bool
    {
        $value = $request->query->all()[$name] ?? null;
        if ($value === null) {
            return null;
        }

        return match ($value) {
            '1' => true,
            '0' => false,
            default => throw ProblemException::badRequest(sprintf('"%s" must be 0 or 1.', $name)),
        };
    }

    /**
     * Texts of a list "name[]=…", each value once; null if the parameter is missing.
     *
     * @return list<string>|null
     */
    public static function texts(Request $request, string $name, int $maxItems, int $maxLength): ?array
    {
        $values = $request->query->all()[$name] ?? null;
        if ($values === null) {
            return null;
        }
        if (!\is_array($values) || !array_is_list($values) || $values === [] || \count($values) > $maxItems) {
            throw ProblemException::badRequest(sprintf('"%s[]" must be a list of 1 to %d values.', $name, $maxItems));
        }
        $list = [];
        foreach ($values as $value) {
            if (!\is_string($value) || $value === '' || mb_strlen($value) > $maxLength) {
                throw ProblemException::badRequest(sprintf('The values of "%s[]" must be texts of 1 to %d characters.', $name, $maxLength));
            }
            if (!\in_array($value, $list, true)) {
                $list[] = $value;
            }
        }

        return $list;
    }

    /**
     * Ids of a list "name[]=…", each id once; null if the parameter is missing.
     *
     * @return list<int>|null
     */
    public static function ids(Request $request, string $name, int $maxItems): ?array
    {
        $values = self::texts($request, $name, $maxItems, 20);
        if ($values === null) {
            return null;
        }
        $ids = [];
        foreach ($values as $value) {
            if (preg_match('/^\d{1,10}$/D', $value) !== 1 || (int) $value < 1) {
                throw ProblemException::badRequest(sprintf('The values of "%s[]" must be ids.', $name));
            }
            $ids[] = (int) $value;
        }

        return array_values(array_unique($ids));
    }
}
