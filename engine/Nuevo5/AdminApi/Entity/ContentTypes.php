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

use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;

/**
 * Names, rights and columns of the content types as the shared records use them: "content-type-<name>" with the
 * internal name in lower case, the ACL resource "custom<name>" also in lower case.
 */
final class ContentTypes
{
    public const PREFIX = 'content-type-';

    public function __construct(private readonly TypeProvider $types)
    {
    }

    /**
     * @return array<string, Type> by the name in the API
     */
    public function all(): array
    {
        $types = [];
        foreach ($this->types->getTypes() as $type) {
            $name = self::PREFIX . str_replace('_', '-', strtolower($type->getInternalName()));
            // Other characters cannot be part of a path; such types are not offered
            if (preg_match('/^[a-z][a-z0-9-]{0,99}$/D', $name) === 1 && !isset($types[$name])) {
                $types[$name] = $type;
            }
        }

        return $types;
    }

    public function get(string $name): ?Type
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function rights(Type $type, string $privilege): array
    {
        return [['custom' . strtolower($type->getInternalName()), $privilege]];
    }

    /**
     * Table of the entries; the name comes from the definition of the type, never from the request.
     */
    public static function table(Type $type): string
    {
        return '`' . str_replace('`', '', $type->getTableName()) . '`';
    }

    public static function column(string $name): string
    {
        return '`' . str_replace('`', '', $name) . '`';
    }

    /**
     * Column shown as the name of an entry: the title field of the type, otherwise its first field.
     */
    public static function labelColumn(Type $type): string
    {
        $names = array_map(static fn (Field $field): string => $field->getName(), array_values($type->getFields()));
        $title = $type->getViewTitleFieldName();

        return self::column(\in_array($title, $names, true) ? $title : ($names[0] ?? 'id'));
    }
}
