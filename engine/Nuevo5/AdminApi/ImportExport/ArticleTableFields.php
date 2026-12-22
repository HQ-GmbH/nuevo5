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

namespace Nuevo5\AdminApi\ImportExport;

use Nuevo5\AdminApi\Article\ArticleFilterFields;
use Nuevo5\AdminApi\Article\MassEditOperations;
use Nuevo5\AdminApi\Form\ArticleLegalInput;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;

/**
 * Fields (columns) of the import and export of articles (docs/ROADMAP.md, "Import und Export von Artikeln"). One row
 * of a file is one variant, identified by its article number ("number").
 *
 * Fixed fields: {@see self::FIELDS}. In addition per customer group "price.<key>" (price list: "19.99" from quantity
 * 1 or graduated "1:19.99|10:17.99", as the group enters prices, gross or net) and "pseudoPrice.<key>" (pseudo price
 * from quantity 1); the legal information of the article page (C3c9) as "legal.<name>"; the free text fields of
 * s_articles_attributes that the mass editing can change as "attr.<column>".
 *
 * Types: text, html, boolean, integer, number, date, datetime, select (free text fields), ids (category ids),
 * supplier (manufacturer by name), tax (tax rate in percent), prices, options (configurator options,
 * {@see ImportConfigurator}), properties (values of properties, {@see ImportProperties}), images (media or addresses,
 * {@see ImportImages}), unit (unit of measure by short form or name, {@see ImportUnits}).
 *
 * Variants (second stage, 20.12.2026): "mainNumber" is the number of the main variant of the article; a row with an
 * unknown number and the number of an existing (or earlier created) main variant creates a further variant of that
 * article with the options of "configurator". A new article with "configurator" gets a configurator with these groups
 * and options. "clear": an empty cell empties the field when
 * the import option "emptyCells" is "clear"; empty cells of the other fields are always skipped. "create": only used
 * when an article is created (the tax rate is changed on the article page, because prices depend on it).
 *
 * The labels of the fixed fields are in the new backend (admin-app/src/features/article-import/i18n.ts); files use the
 * names of the fields as column headers, so that an export can be imported again without assigning columns.
 */
final class ArticleTableFields
{
    public const KEY = 'number';

    public const GROUP_KEY = 'key';
    public const GROUP_ARTICLE = 'article';
    public const GROUP_VARIANT = 'variant';
    public const GROUP_PRICE = 'price';
    public const GROUP_LEGAL = 'legal';
    public const GROUP_ATTRIBUTE = 'attribute';

    public const PRICE_PREFIX = 'price.';

    public const PSEUDO_PRICE_PREFIX = 'pseudoPrice.';

    public const LEGAL_PREFIX = 'legal.';

    /**
     * Legal information that can be imported: as the card "Rechtliche Angaben" without the label image (a file of
     * the media manager).
     */
    public const LEGAL_FIELDS = ['identifier', 'warnings', 'guaranteeYears', 'perishableNotice'];

    public const FIELDS = [
        'number' => ['group' => self::GROUP_KEY, 'type' => 'text'],
        'mainNumber' => ['group' => self::GROUP_VARIANT, 'type' => 'text', 'create' => true],
        'configurator' => ['group' => self::GROUP_VARIANT, 'type' => 'options', 'create' => true],
        'name' => ['group' => self::GROUP_ARTICLE, 'type' => 'text'],
        'active' => ['group' => self::GROUP_ARTICLE, 'type' => 'boolean'],
        'highlight' => ['group' => self::GROUP_ARTICLE, 'type' => 'boolean'],
        'supplier' => ['group' => self::GROUP_ARTICLE, 'type' => 'supplier'],
        'tax' => ['group' => self::GROUP_ARTICLE, 'type' => 'tax', 'create' => true],
        'description' => ['group' => self::GROUP_ARTICLE, 'type' => 'text', 'clear' => true],
        'descriptionLong' => ['group' => self::GROUP_ARTICLE, 'type' => 'html', 'clear' => true],
        'keywords' => ['group' => self::GROUP_ARTICLE, 'type' => 'text', 'clear' => true],
        'metaTitle' => ['group' => self::GROUP_ARTICLE, 'type' => 'text', 'clear' => true],
        'categories' => ['group' => self::GROUP_ARTICLE, 'type' => 'ids', 'clear' => true],
        'propertyGroup' => ['group' => self::GROUP_ARTICLE, 'type' => 'text'],
        'properties' => ['group' => self::GROUP_ARTICLE, 'type' => 'properties', 'clear' => true],
        'images' => ['group' => self::GROUP_ARTICLE, 'type' => 'images', 'clear' => true],
        'additionalText' => ['group' => self::GROUP_VARIANT, 'type' => 'text', 'clear' => true],
        'variantActive' => ['group' => self::GROUP_VARIANT, 'type' => 'boolean'],
        'inStock' => ['group' => self::GROUP_VARIANT, 'type' => 'integer'],
        'stockMin' => ['group' => self::GROUP_VARIANT, 'type' => 'integer'],
        'lastStock' => ['group' => self::GROUP_VARIANT, 'type' => 'boolean'],
        'shippingFree' => ['group' => self::GROUP_VARIANT, 'type' => 'boolean'],
        'shippingTime' => ['group' => self::GROUP_VARIANT, 'type' => 'text', 'clear' => true],
        'releaseDate' => ['group' => self::GROUP_VARIANT, 'type' => 'date', 'clear' => true],
        'weight' => ['group' => self::GROUP_VARIANT, 'type' => 'number', 'clear' => true],
        'width' => ['group' => self::GROUP_VARIANT, 'type' => 'number', 'clear' => true],
        'height' => ['group' => self::GROUP_VARIANT, 'type' => 'number', 'clear' => true],
        'length' => ['group' => self::GROUP_VARIANT, 'type' => 'number', 'clear' => true],
        'purchasePrice' => ['group' => self::GROUP_VARIANT, 'type' => 'number'],
        'unit' => ['group' => self::GROUP_VARIANT, 'type' => 'unit', 'clear' => true],
        'purchaseUnit' => ['group' => self::GROUP_VARIANT, 'type' => 'number', 'clear' => true],
        'referenceUnit' => ['group' => self::GROUP_VARIANT, 'type' => 'number', 'clear' => true],
        'ean' => ['group' => self::GROUP_VARIANT, 'type' => 'text', 'clear' => true],
        'supplierNumber' => ['group' => self::GROUP_VARIANT, 'type' => 'text', 'clear' => true],
        'packUnit' => ['group' => self::GROUP_VARIANT, 'type' => 'text', 'clear' => true],
        'minPurchase' => ['group' => self::GROUP_VARIANT, 'type' => 'integer'],
        'purchaseSteps' => ['group' => self::GROUP_VARIANT, 'type' => 'integer', 'clear' => true],
        'maxPurchase' => ['group' => self::GROUP_VARIANT, 'type' => 'integer', 'clear' => true],
    ];

    /**
     * Types of the free text fields (field descriptions of AttributeForm) => types of the table.
     */
    private const ATTRIBUTE_TYPES = [
        ConfigFieldMapper::TYPE_TEXT => 'text',
        ConfigFieldMapper::TYPE_TEXTAREA => 'text',
        ConfigFieldMapper::TYPE_HTML => 'html',
        ConfigFieldMapper::TYPE_INTEGER => 'integer',
        ConfigFieldMapper::TYPE_FLOAT => 'number',
        ConfigFieldMapper::TYPE_BOOLEAN => 'boolean',
        ConfigFieldMapper::TYPE_DATE => 'date',
        ConfigFieldMapper::TYPE_DATETIME => 'datetime',
        ConfigFieldMapper::TYPE_SELECT => 'select',
    ];

    /**
     * All fields: the fixed ones, prices and pseudo prices per customer group, legal information, free text fields.
     *
     * @param list<array{key: string, name: string}> $customerGroups
     * @param list<array<string, mixed>>             $attributeFields descriptions of AttributeForm::describe()
     *
     * @return array<string, array<string, mixed>> name => {group, type, clear, create, label?, customerGroup?, attribute?, legal?, options?}
     */
    public static function all(array $customerGroups, array $attributeFields): array
    {
        $fields = [];
        foreach (self::FIELDS as $name => $definition) {
            $fields[$name] = ['group' => $definition['group'], 'type' => $definition['type'], 'clear' => $definition['clear'] ?? false, 'create' => $definition['create'] ?? false];
        }
        foreach ($customerGroups as $group) {
            $fields[self::PRICE_PREFIX . $group['key']] = ['group' => self::GROUP_PRICE, 'type' => 'prices', 'clear' => false, 'create' => false, 'customerGroup' => $group['key'], 'label' => $group['name']];
            $fields[self::PSEUDO_PRICE_PREFIX . $group['key']] = ['group' => self::GROUP_PRICE, 'type' => 'number', 'clear' => true, 'create' => false, 'customerGroup' => $group['key'], 'label' => $group['name']];
        }
        $legal = [];
        foreach ($attributeFields as $field) {
            $legal[(string) ($field['name'] ?? '')] = $field;
        }
        foreach (self::LEGAL_FIELDS as $name) {
            $attribute = $legal[ArticleLegalInput::COLUMNS[$name]] ?? null;
            if ($attribute === null) {
                continue;
            }
            $fields[self::LEGAL_PREFIX . $name] = ['group' => self::GROUP_LEGAL, 'type' => 'text', 'clear' => true, 'create' => false, 'legal' => $name, 'attribute' => $attribute, 'label' => $attribute['label'] ?? $name];
        }
        foreach (MassEditOperations::attributeFields($attributeFields) as $name => $attribute) {
            $type = self::ATTRIBUTE_TYPES[(string) ($attribute['type'] ?? '')] ?? null;
            if ($type === null || ($type === 'select' && ($attribute['multiple'] ?? false) === true)) {
                continue;
            }
            $field = ['group' => self::GROUP_ATTRIBUTE, 'type' => $type, 'clear' => $type !== 'boolean', 'create' => false, 'attribute' => $attribute, 'label' => $attribute['label'] ?? $attribute['name']];
            if (isset($attribute['options'])) {
                $field['options'] = $attribute['options'];
            }
            $fields[$name] = $field;
        }

        return $fields;
    }

    /**
     * Fields for clients: name, group, type and what they can do; labels of fixed fields come from the client.
     *
     * @param array<string, array<string, mixed>> $fields of {@see self::all()}
     *
     * @return list<array<string, mixed>>
     */
    public static function describe(array $fields): array
    {
        $list = [];
        foreach ($fields as $name => $field) {
            $entry = ['name' => $name, 'group' => $field['group'], 'type' => $field['type'], 'clear' => $field['clear'], 'createOnly' => $field['create']];
            foreach (['label', 'customerGroup', 'options'] as $key) {
                if (isset($field[$key])) {
                    $entry[$key] = $field[$key];
                }
            }
            if (isset($field['attribute']['help']) && \is_string($field['attribute']['help']) && $field['attribute']['help'] !== '') {
                $entry['help'] = $field['attribute']['help'];
            }
            $list[] = $entry;
        }

        return $list;
    }

    /**
     * Column of a free text field ("attr.<column>"), or null.
     */
    public static function attributeColumn(string $name): ?string
    {
        return str_starts_with($name, ArticleFilterFields::ATTRIBUTE_PREFIX) ? substr($name, \strlen(ArticleFilterFields::ATTRIBUTE_PREFIX)) : null;
    }

    /**
     * Default fields of an export: all fixed fields, price and pseudo price of every customer group, the legal
     * information; free text fields only when chosen.
     *
     * @param array<string, array<string, mixed>> $fields of {@see self::all()}
     *
     * @return list<string>
     */
    public static function defaultExport(array $fields): array
    {
        return array_values(array_filter(array_keys($fields), static fn (string $name): bool => $fields[$name]['group'] !== self::GROUP_ATTRIBUTE));
    }
}
