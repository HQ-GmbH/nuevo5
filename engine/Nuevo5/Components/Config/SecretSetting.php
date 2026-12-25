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

namespace Nuevo5\Components\Config;

/**
 * Settings (elements of configuration forms) whose value nobody shall read in the browser: secrets and hidden settings.
 *
 * A secret has the type "password", the option "inputType" with the value "password" or the option "secret". Its value
 * is replaced by MASK; whoever saves MASK changes nothing. A hidden setting has the option "hidden".
 */
final class SecretSetting
{
    public const MASK = '********';

    /**
     * @param array<mixed> $options options of the element
     */
    public static function isSecret(string $type, array $options): bool
    {
        return strtolower($type) === 'password'
            || self::option($options, 'inputType') === 'password'
            || filter_var(self::option($options, 'secret'), \FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param array<mixed> $options options of the element
     */
    public static function isHidden(array $options): bool
    {
        return (bool) self::option($options, 'hidden');
    }

    /**
     * The mask instead of a stored value; empty values stay empty, so that it is visible that nothing is stored.
     */
    public static function mask(mixed $value): mixed
    {
        return \in_array($value, [null, '', false, []], true) ? $value : self::MASK;
    }

    /**
     * Value of the option; as in the Ext JS form, "attributes" may contain further ones.
     *
     * @param array<mixed> $options
     */
    private static function option(array $options, string $name): mixed
    {
        $attributes = $options['attributes'] ?? null;

        return $options[$name] ?? (\is_array($attributes) ? $attributes[$name] ?? null : null);
    }
}
