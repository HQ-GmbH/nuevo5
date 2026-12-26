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

namespace Nuevo5\PluginMigration\Support;

use PhpParser\Node;

/**
 * Type of a parameter with the default value null: "Foo" → "?Foo", "A|B" → "A|B|null".
 */
final class NullableType
{
    /**
     * @return Node\NullableType|Node\UnionType|null null if the type takes null already or if there is none
     */
    public static function of(?Node $type): Node\NullableType|Node\UnionType|null
    {
        if ($type instanceof Node\Name || ($type instanceof Node\Identifier && !\in_array($type->toLowerString(), ['mixed', 'null'], true))) {
            return new Node\NullableType($type);
        }
        if (!$type instanceof Node\UnionType) {
            return null;
        }
        foreach ($type->types as $part) {
            if ($part instanceof Node\Identifier && \in_array($part->toLowerString(), ['null', 'mixed'], true)) {
                return null;
            }
        }

        return new Node\UnionType([...$type->types, new Node\Identifier('null')]);
    }
}
