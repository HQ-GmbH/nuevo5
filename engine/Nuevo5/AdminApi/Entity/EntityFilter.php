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

namespace Nuevo5\AdminApi\Entity;

use Doctrine\DBAL\ParameterType;

/**
 * Filter of a TableEntityType: type of the value and the condition with the placeholder ":value".
 */
final class EntityFilter
{
    public const BOOLEAN = 'boolean';
    public const INTEGER = 'integer';
    public const STRING = 'string';

    private const MAX_TEXT = 100;

    /**
     * @param self::BOOLEAN|self::INTEGER|self::STRING $type
     * @param string                                   $condition e.g. "e.active = :value"
     * @param string|null                              $ifFalse   condition for the boolean value false instead of $condition; then neither has a placeholder
     */
    public function __construct(
        public readonly string $type,
        public readonly string $condition,
        public readonly ?string $ifFalse = null,
    ) {
    }

    /**
     * Condition with its value; $parameter is the name of the placeholder.
     *
     * @return array{sql: string, value: int|string|null, type: ParameterType}
     */
    public function apply(string $name, string $parameter, string $value): array
    {
        if ($this->type === self::BOOLEAN) {
            $boolean = match ($value) {
                '1', 'true' => 1,
                '0', 'false' => 0,
                default => throw new InvalidEntityFilterException(sprintf('The filter "%s" must be 1 or 0.', $name)),
            };
            if ($this->ifFalse !== null) {
                return ['sql' => $boolean === 1 ? $this->condition : $this->ifFalse, 'value' => null, 'type' => ParameterType::NULL];
            }

            return ['sql' => $this->sql($parameter), 'value' => $boolean, 'type' => ParameterType::INTEGER];
        }
        if ($this->type === self::INTEGER) {
            if (preg_match('/^-?\d{1,10}$/D', $value) !== 1) {
                throw new InvalidEntityFilterException(sprintf('The filter "%s" must be a whole number.', $name));
            }

            return ['sql' => $this->sql($parameter), 'value' => (int) $value, 'type' => ParameterType::INTEGER];
        }
        if (mb_strlen($value) > self::MAX_TEXT) {
            throw new InvalidEntityFilterException(sprintf('The filter "%s" must be text of at most %d characters.', $name, self::MAX_TEXT));
        }

        return ['sql' => $this->sql($parameter), 'value' => $value, 'type' => ParameterType::STRING];
    }

    private function sql(string $parameter): string
    {
        return str_replace(':value', ':' . $parameter, $this->condition);
    }
}
