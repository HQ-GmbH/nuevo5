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

namespace Nuevo5\AdminApi\UserSettings;

use InvalidArgumentException;

/**
 * One setting a backend user keeps for the own account, e.g. the hidden columns of the lists. The value is a JSON
 * object; "schema" describes it ({@see SettingSchema}) and is checked when writing and when reading.
 */
final class UserSetting
{
    public const NAME_PATTERN = '/^nuevo5\.[a-z][a-z0-9-]{0,62}$/D';

    private const MAX_BYTES = 65536;

    /**
     * @param array<string, mixed> $schema   schema of type "object"; no property may be required, as missing ones are
     *                                       filled with the default
     * @param array<string, mixed> $default  value without a stored one, also for every missing property
     * @param int                  $maxBytes size of the stored JSON
     */
    public function __construct(
        public readonly string $name,
        public readonly array $schema,
        public readonly array $default,
        public readonly int $maxBytes = 16384,
    ) {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException(sprintf('User setting "%s": the name must be "nuevo5." with lower case letters, digits and "-".', $name));
        }
        if (($schema['type'] ?? null) !== 'object' || ($schema['required'] ?? []) !== []) {
            throw new InvalidArgumentException(sprintf('User setting "%s": the value must be an object without required properties.', $name));
        }
        if ($maxBytes < 1 || $maxBytes > self::MAX_BYTES) {
            throw new InvalidArgumentException(sprintf('User setting "%s": at most %d bytes are possible.', $name, self::MAX_BYTES));
        }
        if (SettingSchema::check($default, $schema) !== []) {
            throw new InvalidArgumentException(sprintf('User setting "%s": the default does not match the schema.', $name));
        }
    }
}
