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

namespace Nuevo5\AdminApi\ContentType;

use Shopware\Bundle\ContentTypeBundle\Structs\Type;

/**
 * Checks the technical names a definition of the classic module has. They become a table and its columns.
 *
 * The classic module makes the names from the labels, so they can start with a digit or be a reserved word, which
 * {@see TypeInput} does not accept for new types.
 */
final class TypeNames
{
    private const PATTERN = '/^[A-Za-z0-9_]+$/D';

    /**
     * Names that are stored already only have to fit the pattern; length and reserved names count for new ones.
     *
     * @param list<string>|null $storedFields names of the fields of the stored type, null for a new type
     *
     * @return string|null the first name that is not allowed
     */
    public static function firstInvalid(Type $type, ?array $storedFields): ?string
    {
        $name = $type->getInternalName();
        if (!self::fits($name) || ($storedFields === null && (\strlen($name) > TypeInput::NAME_LENGTH || ReservedNames::isType($name)))) {
            return $name;
        }
        foreach ($type->getFields() as $field) {
            $name = $field->getName();
            if (!self::fits($name)) {
                return $name;
            }
            if (\in_array($name, $storedFields ?? [], true)) {
                continue;
            }
            if (\strlen($name) > TypeInput::FIELD_NAME_LENGTH || \in_array(strtolower($name), ReservedNames::COLUMNS, true)) {
                return $name;
            }
        }

        return null;
    }

    private static function fits(string $name): bool
    {
        return preg_match(self::PATTERN, $name) === 1;
    }
}
