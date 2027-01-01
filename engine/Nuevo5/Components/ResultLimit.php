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

namespace Nuevo5\Components;

use TypeError;

/**
 * Offset and limit of query builders ("first result" and "max results").
 *
 * Doctrine ORM 3 and DBAL 4 type setFirstResult() and setMaxResults() as int; ORM 2 and DBAL 2/3 took any value.
 * Request parameters are strings, so code that passed them on directly fails with a TypeError in files with
 * strict_types. The query builders of the core accept such values via normalize() and report a deprecation; the core
 * itself casts explicitly (e.g. with toNullableInt()) and does not use the bridge.
 */
final class ResultLimit
{
    /**
     * Largest offset that the database and the search server take. Both are signed 32-bit numbers at the least.
     */
    public const MAX_OFFSET = 2147483647;

    private function __construct()
    {
    }

    /**
     * Number of a page as a visitor may have typed it: at least 1, and small enough that its offset can be calculated.
     * A number behind the last page stays one, so that the list answers as to any other missing page.
     */
    public static function page(mixed $page, int $perPage): int
    {
        $perPage = max(1, $perPage);

        return max(1, min(\is_scalar($page) ? (int) $page : 1, intdiv(self::MAX_OFFSET, $perPage)));
    }

    /**
     * Converts a limit that may be missing: null and the empty string mean "no limit", everything else is cast to int.
     */
    public static function toNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return \is_int($value) ? $value : (int) $value;
    }

    /**
     * Bridge for the query builders of the core: integers (and null, if allowed) pass unchanged; numeric strings and
     * floats with an integral value are converted and reported as deprecation; other values throw a TypeError like the
     * typed method of Doctrine.
     *
     * @param string $bridge   identifier of the bridge for {@see BridgeDeprecation::trigger()}
     * @param string $method   method name for messages, e.g. "QueryBuilder::setMaxResults"
     * @param bool   $nullable whether the method of Doctrine accepts null
     *
     * @return ($nullable is true ? int|null : int)
     */
    public static function normalize(mixed $value, string $bridge, string $method, bool $nullable): ?int
    {
        if (\is_int($value) || ($value === null && $nullable)) {
            return $value;
        }

        if ($value === null) {
            BridgeDeprecation::trigger($bridge, '%s() with null is not supported by Doctrine any more; nuevo5 uses 0. Pass an integer.', $method);

            return 0;
        }

        $converted = self::integralValue($value);
        if ($converted === null) {
            throw new TypeError(\sprintf('%s(): Argument #1 must be of type %s, %s given', $method, $nullable ? '?int' : 'int', get_debug_type($value)));
        }

        BridgeDeprecation::trigger($bridge, '%s() with a value of type %s is not supported by Doctrine any more; nuevo5 converts it to an integer. Cast the value to int, e.g. (int) $request->getParam(\'limit\').', $method, get_debug_type($value));

        return $converted;
    }

    /**
     * Integer value of a numeric string or float without fractional part, null for everything else.
     */
    private static function integralValue(mixed $value): ?int
    {
        if (\is_string($value)) {
            // PHP accepts leading and trailing whitespace in numeric strings, too.
            $value = trim($value);
            if (!is_numeric($value)) {
                return null;
            }
            $value += 0;
            if (\is_int($value)) {
                return $value;
            }
        }

        if (\is_float($value) && is_finite($value) && floor($value) === $value
            && $value >= (float) \PHP_INT_MIN && $value < (float) \PHP_INT_MAX
        ) {
            return (int) $value;
        }

        return null;
    }
}
