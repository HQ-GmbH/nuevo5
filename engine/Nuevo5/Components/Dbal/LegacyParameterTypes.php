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

namespace Nuevo5\Components\Dbal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Nuevo5\Components\BridgeDeprecation;

/**
 * Bridge for plugins: Doctrine DBAL 3 accepted parameter types as integers (ParameterType::* and \PDO::PARAM_* constants,
 * Connection::PARAM_INT_ARRAY and Connection::PARAM_STR_ARRAY). Doctrine DBAL 4 only accepts the enums ParameterType
 * and ArrayParameterType (or type names and Type instances). This class converts the former integer values.
 *
 * @internal
 */
final class LegacyParameterTypes
{
    /**
     * Integer values of Doctrine DBAL 3 (ParameterType, ArrayParameterType = ParameterType + 100).
     */
    private const MAP = [
        0 => ParameterType::NULL,
        1 => ParameterType::INTEGER,
        2 => ParameterType::STRING,
        3 => ParameterType::LARGE_OBJECT,
        5 => ParameterType::BOOLEAN,
        16 => ParameterType::BINARY,
        17 => ParameterType::ASCII,
        101 => ArrayParameterType::INTEGER,
        102 => ArrayParameterType::STRING,
        116 => ArrayParameterType::BINARY,
        117 => ArrayParameterType::ASCII,
    ];

    private function __construct()
    {
    }

    /**
     * Returns the enum for an integer type of Doctrine DBAL 3 (also as numeric string, as passed by callers without
     * strict types); all other values are returned unchanged.
     */
    public static function normalize(mixed $type): mixed
    {
        if (\is_string($type) && ctype_digit($type)) {
            $type = (int) $type;
        }

        if (!\is_int($type) || !isset(self::MAP[$type])) {
            return $type;
        }

        BridgeDeprecation::trigger(
            'dbal-parameter-type-integer',
            'Parameter types as integers (e.g. \PDO::PARAM_INT or Connection::PARAM_INT_ARRAY) are not supported by Doctrine DBAL 4; nuevo5 converts them. Use the enums ParameterType and ArrayParameterType instead.'
        );

        return self::MAP[$type];
    }

    /**
     * @template TKey of array-key
     *
     * @param array<TKey, mixed> $types
     *
     * @return array<TKey, mixed>
     */
    public static function normalizeAll(array $types): array
    {
        foreach ($types as $key => $type) {
            if (\is_int($type) || \is_string($type)) {
                $types[$key] = self::normalize($type);
            }
        }

        return $types;
    }
}
