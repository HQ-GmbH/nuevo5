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

use Doctrine\DBAL\Types\Types;
use Shopware\Bundle\ContentTypeBundle\Field\FieldInterface;
use Shopware\Bundle\ContentTypeBundle\Field\ResolveableFieldInterface;

/**
 * Kinds of input a field can have: those of the shop, those of plugins (tag "shopware.bundle.content_type.field") and
 * for every content type one that links to one of its entries and one that links to several.
 */
final class FieldTypes
{
    public const SINGLE = '-field';
    public const LIST = '-grid';

    private const KINDS = [
        'text' => FieldType::KIND_TEXT,
        'nourl' => FieldType::KIND_TEXT,
        'textarea' => FieldType::KIND_LONG,
        'tinymce' => FieldType::KIND_HTML,
        'aceeditor' => FieldType::KIND_CODE,
        'integer' => FieldType::KIND_INTEGER,
        'checkbox' => FieldType::KIND_BOOLEAN,
        'date' => FieldType::KIND_DATE,
        'combobox' => FieldType::KIND_CHOICE,
        'media' => FieldType::KIND_MEDIA,
        'media-grid' => FieldType::KIND_MEDIA,
        'product-field' => FieldType::KIND_RECORD,
        'product-grid' => FieldType::KIND_RECORD,
        'shop-field' => FieldType::KIND_RECORD,
        'shop-grid' => FieldType::KIND_RECORD,
    ];

    private const TARGETS = [
        'media' => 'media',
        'media-grid' => 'media',
        'product-field' => 'product',
        'product-grid' => 'product',
        'shop-field' => 'shop',
        'shop-grid' => 'shop',
    ];

    /**
     * @param array<string, class-string> $fieldAlias parameter shopware.bundle.content_type.field_alias
     */
    public function __construct(private readonly array $fieldAlias)
    {
    }

    /**
     * @param list<string> $typeNames technical names of the content types
     *
     * @return list<FieldType>
     */
    public function all(array $typeNames): array
    {
        $names = array_map(strval(...), array_keys($this->fieldAlias));
        foreach ($typeNames as $type) {
            array_push($names, $type . self::SINGLE, $type . self::LIST);
        }

        return array_map(fn (string $name): FieldType => $this->get($name, $typeNames), $names);
    }

    /**
     * Names no content type can have: a type "product" would bring its own "product-field", and the shop would take it
     * for the kind of input of the same name in every other type.
     *
     * @return list<string>
     */
    public function reservedTypeNames(): array
    {
        $names = [];
        foreach (array_map(strval(...), array_keys($this->fieldAlias)) as $kind) {
            foreach ([self::SINGLE, self::LIST] as $suffix) {
                if (str_ends_with($kind, $suffix)) {
                    $names[] = strtolower(substr($kind, 0, -\strlen($suffix)));
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Also for a kind of input that does not exist any more: the shop stores its values as text.
     *
     * @param list<string> $typeNames
     */
    public function get(string $name, array $typeNames): FieldType
    {
        $class = $this->fieldAlias[$name] ?? null;
        if ($class !== null && is_subclass_of($class, FieldInterface::class)) {
            $target = self::TARGETS[$name] ?? null;
            if ($target === null && !isset(self::KINDS[$name]) && is_subclass_of($class, ResolveableFieldInterface::class)) {
                $target = 'plugin';
            }

            return new FieldType($name, self::KINDS[$name] ?? FieldType::KIND_OTHER, $target, null, $class::isMultiple(), $class::getDbalType());
        }
        foreach ($typeNames as $type) {
            if ($name === $type . self::SINGLE || $name === $type . self::LIST) {
                return new FieldType($name, FieldType::KIND_RECORD, 'content-type', $type, $name === $type . self::LIST, Types::STRING);
            }
        }
        // Older definitions can name the class itself
        if (class_exists($name) && is_subclass_of($name, FieldInterface::class)) {
            return new FieldType($name, FieldType::KIND_OTHER, is_subclass_of($name, ResolveableFieldInterface::class) ? 'plugin' : null, null, $name::isMultiple(), $name::getDbalType());
        }

        return new FieldType($name, FieldType::KIND_OTHER, null, null, false, Types::TEXT, false);
    }
}
