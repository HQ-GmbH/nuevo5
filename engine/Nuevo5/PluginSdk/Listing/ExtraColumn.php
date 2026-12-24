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

namespace Nuevo5\PluginSdk\Listing;

use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Column a plugin adds to a list ({@see ListColumnProvider}). The list knows it as "ext.<prefix>.<name>".
 */
#[PluginApi]
final class ExtraColumn
{
    public const TYPE_TEXT = 'text';
    public const TYPE_INTEGER = 'integer';
    public const TYPE_DECIMAL = 'decimal';

    /**
     * In the list of orders in the currency of the order, elsewhere a number with two decimals
     */
    public const TYPE_MONEY = 'money';
    public const TYPE_BOOLEAN = 'boolean';

    /**
     * "2026-12-23"
     */
    public const TYPE_DATE = 'date';

    /**
     * "2026-12-23 14:05:00" as in the database, or with an offset
     */
    public const TYPE_DATETIME = 'datetime';

    private const TYPES = [self::TYPE_TEXT, self::TYPE_INTEGER, self::TYPE_DECIMAL, self::TYPE_MONEY, self::TYPE_BOOLEAN, self::TYPE_DATE, self::TYPE_DATETIME];

    /**
     * @param string $name    a letter, then letters, digits, "_" or "-", at most 40 characters. Never change it: users keep it in their choice of columns
     * @param string $label   title in the language asked for, at most 100 characters
     * @param string $type    one of the constants TYPE_*
     * @param bool   $visible shown until the user hides it; without it the user switches the column on
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type,
        public readonly bool $visible = false,
    ) {
        if (preg_match('/^[a-z][a-z0-9_-]{0,39}$/iD', $name) !== 1) {
            throw new InvalidArgumentException('The name of a column is a letter followed by letters, digits, "_" or "-", at most 40 characters.');
        }
        if (trim($label) === '' || mb_strlen($label) > 100) {
            throw new InvalidArgumentException(\sprintf('The column "%s" needs a label of at most 100 characters.', $name));
        }
        if (!\in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(\sprintf('The column "%s" needs one of the types %s.', $name, implode(', ', self::TYPES)));
        }
    }
}
