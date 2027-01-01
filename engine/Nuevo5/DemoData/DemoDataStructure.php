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

namespace Nuevo5\DemoData;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Of which rows a record of the demo data consists: its own row, the rows that belong to it and its translations. Notes,
 * fingerprints, the search for references and the removal all use this list.
 *
 * @phpstan-type Row array{alias: string, table: string, key: string, values: array<string, string|null>, owners: list<int>, counted: bool}
 */
final class DemoDataStructure
{
    public const ARTICLE = 's_articles';
    public const VARIANT = 's_articles_details';
    public const BLOG_POST = 's_blog';
    public const CATEGORY = 's_categories';
    public const MANUFACTURER = 's_articles_supplier';
    public const EMOTION = 's_emotion';
    public const MEDIA = 's_media';
    public const PREMIUM = 's_addon_premiums';
    public const PROPERTY_SET = 's_filter';
    public const PROPERTY = 's_filter_options';
    public const PROPERTY_VALUE = 's_filter_values';
    public const CONFIGURATOR_SET = 's_article_configurator_sets';
    public const CONFIGURATOR_GROUP = 's_article_configurator_groups';
    public const CONFIGURATOR_OPTION = 's_article_configurator_options';
    public const THEME_VALUE = 's_core_templates_config_values';
    public const SNIPPET = 's_core_snippets';

    /**
     * Table of the record => type in the API
     */
    public const TYPES = [
        self::ARTICLE => 'article',
        self::BLOG_POST => 'blog-article',
        self::EMOTION => 'emotion',
        self::PREMIUM => 'premium',
        self::CATEGORY => 'category',
        self::MANUFACTURER => 'manufacturer',
        self::PROPERTY_SET => 'property-set',
        self::PROPERTY => 'property-group',
        self::PROPERTY_VALUE => 'property-value',
        self::CONFIGURATOR_SET => 'configurator-set',
        self::CONFIGURATOR_GROUP => 'configurator-group',
        self::CONFIGURATOR_OPTION => 'configurator-option',
        self::MEDIA => 'media',
        self::THEME_VALUE => 'theme-setting',
        self::SNIPPET => 'snippet',
    ];

    /**
     * Table of the record => tables of its rows => column that names the row they belong to => that table. Several
     * columns: one of them is enough. "#" separates a second use of the same table.
     */
    private const ROWS = [
        self::ARTICLE => [
            self::VARIANT => ['articleID' => self::ARTICLE],
            's_articles_attributes' => ['articledetailsID' => self::VARIANT],
            's_articles_prices' => ['articledetailsID' => self::VARIANT],
            's_articles_prices_attributes' => ['priceID' => 's_articles_prices'],
            's_article_configurator_option_relations' => ['article_id' => self::VARIANT],
            's_articles_img' => ['articleID' => self::ARTICLE, 'article_detail_id' => self::VARIANT],
            's_articles_img_attributes' => ['imageID' => 's_articles_img'],
            's_article_img_mappings' => ['image_id' => 's_articles_img'],
            's_article_img_mapping_rules' => ['mapping_id' => 's_article_img_mappings'],
            's_articles_categories' => ['articleID' => self::ARTICLE],
            's_articles_categories_seo' => ['article_id' => self::ARTICLE],
            's_articles_avoid_customergroups' => ['articleID' => self::ARTICLE],
            's_articles_relationships' => ['articleID' => self::ARTICLE],
            's_articles_similar' => ['articleID' => self::ARTICLE],
            's_filter_articles' => ['articleID' => self::ARTICLE],
            's_articles_information' => ['articleID' => self::ARTICLE],
            's_articles_information_attributes' => ['informationID' => 's_articles_information'],
            's_articles_downloads' => ['articleID' => self::ARTICLE],
            's_articles_downloads_attributes' => ['downloadID' => 's_articles_downloads'],
            's_articles_esd' => ['articleID' => self::ARTICLE],
            's_articles_esd_attributes' => ['esdID' => 's_articles_esd'],
            's_articles_esd_serials' => ['esdID' => 's_articles_esd'],
            's_articles_vote' => ['articleID' => self::ARTICLE],
            's_article_configurator_templates' => ['article_id' => self::ARTICLE],
            's_article_configurator_templates_attributes' => ['template_id' => 's_article_configurator_templates'],
            's_article_configurator_template_prices' => ['template_id' => 's_article_configurator_templates'],
            's_article_configurator_template_prices_attributes' => ['template_price_id' => 's_article_configurator_template_prices'],
            's_articles_translations' => ['articleID' => self::ARTICLE],
        ],
        self::BLOG_POST => [
            's_blog_attributes' => ['blog_id' => self::BLOG_POST],
            's_blog_media' => ['blog_id' => self::BLOG_POST],
            's_blog_assigned_articles' => ['blog_id' => self::BLOG_POST],
            's_blog_tags' => ['blog_id' => self::BLOG_POST],
            's_blog_comments' => ['blog_id' => self::BLOG_POST],
        ],
        self::EMOTION => [
            's_emotion_attributes' => ['emotionID' => self::EMOTION],
            's_emotion_categories' => ['emotion_id' => self::EMOTION],
            's_emotion_shops' => ['emotion_id' => self::EMOTION],
            's_emotion_element' => ['emotionID' => self::EMOTION],
            's_emotion_element_value' => ['elementID' => 's_emotion_element'],
            's_emotion_element_viewports' => ['elementID' => 's_emotion_element'],
            's_emotion#preview' => ['preview_id' => self::EMOTION],
            's_emotion_attributes#preview' => ['emotionID' => 's_emotion#preview'],
            's_emotion_categories#preview' => ['emotion_id' => 's_emotion#preview'],
            's_emotion_shops#preview' => ['emotion_id' => 's_emotion#preview'],
            's_emotion_element#preview' => ['emotionID' => 's_emotion#preview'],
            's_emotion_element_value#preview' => ['elementID' => 's_emotion_element#preview'],
            's_emotion_element_viewports#preview' => ['elementID' => 's_emotion_element#preview'],
        ],
        self::PREMIUM => [],
        self::CATEGORY => [
            's_categories_attributes' => ['categoryID' => self::CATEGORY],
            's_categories_avoid_customergroups' => ['categoryID' => self::CATEGORY],
            's_categories_manual_sorting' => ['category_id' => self::CATEGORY],
        ],
        self::MANUFACTURER => [
            's_articles_supplier_attributes' => ['supplierID' => self::MANUFACTURER],
        ],
        self::PROPERTY_SET => [
            's_filter_attributes' => ['filterID' => self::PROPERTY_SET],
            's_filter_relations' => ['groupID' => self::PROPERTY_SET],
        ],
        self::PROPERTY => [
            's_filter_options_attributes' => ['optionID' => self::PROPERTY],
            's_filter_relations' => ['optionID' => self::PROPERTY],
        ],
        self::PROPERTY_VALUE => [
            's_filter_values_attributes' => ['valueID' => self::PROPERTY_VALUE],
        ],
        self::CONFIGURATOR_SET => [
            's_article_configurator_set_group_relations' => ['set_id' => self::CONFIGURATOR_SET],
            's_article_configurator_set_option_relations' => ['set_id' => self::CONFIGURATOR_SET],
            's_article_configurator_dependencies' => ['configurator_set_id' => self::CONFIGURATOR_SET],
            's_article_configurator_price_variations' => ['configurator_set_id' => self::CONFIGURATOR_SET],
        ],
        self::CONFIGURATOR_GROUP => [
            's_article_configurator_groups_attributes' => ['groupID' => self::CONFIGURATOR_GROUP],
        ],
        self::CONFIGURATOR_OPTION => [
            's_article_configurator_options_attributes' => ['optionID' => self::CONFIGURATOR_OPTION],
        ],
        self::MEDIA => [
            's_media_attributes' => ['mediaID' => self::MEDIA],
        ],
        self::THEME_VALUE => [],
        self::SNIPPET => [],
    ];

    /**
     * Table => types of the translations of its rows. Free text fields have the type of their own table.
     */
    private const TRANSLATIONS = [
        self::ARTICLE => ['article'],
        self::VARIANT => ['variant', 'variantMain'],
        's_articles_img' => ['articleimage'],
        's_articles_information' => ['link'],
        's_articles_downloads' => ['download'],
        's_article_configurator_templates' => ['configuratorTemplate'],
        self::BLOG_POST => ['blog'],
        self::EMOTION => ['emotion'],
        's_emotion_element' => ['emotionElement'],
        's_emotion#preview' => ['emotion'],
        's_emotion_element#preview' => ['emotionElement'],
        self::CATEGORY => ['category'],
        self::MANUFACTURER => ['supplier'],
        self::PROPERTY_SET => ['propertygroup'],
        self::PROPERTY => ['propertyoption'],
        self::PROPERTY_VALUE => ['propertyvalue'],
        self::CONFIGURATOR_GROUP => ['configuratorgroup'],
        self::CONFIGURATOR_OPTION => ['configuratoroption'],
        self::MEDIA => ['media'],
    ];

    /**
     * Rows that go with the record and say nothing about changes of the operator: the copy for the preview of a
     * shopping world is made by just looking at it, and the shop writes the other table itself from the translations.
     */
    private const NOT_COUNTED = ['s_articles_translations'];

    private const PREVIEW = '#preview';

    private const TRANSLATION_TABLE = 's_core_translations';

    public function __construct(private readonly Connection $connection, private readonly DemoDataSchema $schema)
    {
    }

    /**
     * Columns that name the record a row belongs to: a row with such a reference is part of that record.
     *
     * @return list<string> columns of this table, "table.column" without a table
     */
    public static function keys(?string $table = null): array
    {
        $keys = [];
        foreach (self::ROWS as $tables) {
            foreach ($tables as $alias => $columns) {
                $name = self::table($alias);
                foreach ($table === null || $table === $name ? array_keys($columns) : [] as $column) {
                    $keys[] = $table === null ? $name . '.' . $column : $column;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @return array<string, string> table of a row => type of the record it belongs to
     */
    public static function rowTypes(): array
    {
        $types = [];
        foreach (self::ROWS as $root => $tables) {
            $types[$root] = self::TYPES[$root];
            foreach (array_keys($tables) as $alias) {
                $types[self::table($alias)] ??= self::TYPES[$root];
            }
        }

        return $types;
    }

    /**
     * All rows of these records.
     *
     * @param list<int> $ids
     *
     * @return list<Row> the record itself before its rows, "owners" are the ids of the records
     */
    public function rows(string $root, array $ids): array
    {
        $owners = [];
        $found = $this->fetch($root, $root, ['id' => array_combine($ids, array_map(static fn (int $id): array => [$id], $ids))], true, $owners);
        foreach (self::ROWS[$root] as $alias => $columns) {
            $parents = array_filter(array_map(static fn (string $parent): array => $owners[$parent] ?? [], $columns));
            $counted = !\in_array($alias, self::NOT_COUNTED, true) && !str_ends_with($alias, self::PREVIEW);
            array_push($found, ...$this->fetch($alias, self::table($alias), $parents, $counted, $owners));
        }
        foreach ($this->translationTypes($root) as $alias => $types) {
            foreach (($owners[$alias] ?? []) === [] ? [] : $types as $type) {
                $none = [];
                array_push($found, ...$this->fetch(self::TRANSLATION_TABLE . '#' . $type, self::TRANSLATION_TABLE, ['objectkey' => $owners[$alias]], !str_ends_with($alias, self::PREVIEW), $none, $type));
            }
        }

        return $found;
    }

    /**
     * Keeps others from changing these records until the end of the transaction. At its beginning: everything read after
     * that is the state everybody else has finished by then.
     *
     * @param list<int> $ids
     */
    public function lock(string $root, array $ids): void
    {
        $this->connection->fetchFirstColumn('SELECT id FROM `' . $root . '` WHERE id IN (?) ORDER BY id FOR UPDATE', [$ids], [ArrayParameterType::INTEGER]);
    }

    /**
     * Deletes rows of records, the last ones first. Nothing else has these rows.
     *
     * @param list<Row> $rows
     */
    public function delete(array $rows): void
    {
        $keys = [];
        foreach (array_reverse($rows) as $row) {
            $keys[$row['table']][$row['key']] = array_map(static fn (string $column): ?string => $row['values'][$column], $this->schema->primaryKey($row['table']));
        }
        foreach ($keys as $table => $values) {
            $columns = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $this->schema->primaryKey($table)));
            foreach (array_chunk($values, 500) as $chunk) {
                $places = implode(', ', array_map(static fn (array $key): string => '(' . implode(', ', array_fill(0, \count($key), '?')) . ')', $chunk));
                $this->connection->executeStatement('DELETE FROM `' . $table . '` WHERE (' . $columns . ') IN (' . $places . ')', array_merge(...$chunk));
            }
        }
    }

    private static function table(string $alias): string
    {
        return explode('#', $alias, 2)[0];
    }

    /**
     * @return array<string, list<string>> by alias of the translated rows
     */
    private function translationTypes(string $root): array
    {
        $types = array_intersect_key(self::TRANSLATIONS, [$root => true] + self::ROWS[$root]);
        foreach (self::ROWS[$root] as $alias => $columns) {
            if (str_ends_with(self::table($alias), '_attributes')) {
                $types[reset($columns)][] = self::table($alias);
            }
        }

        return $types;
    }

    /**
     * @param array<string, array<int, list<int>>> $parents column => id of the parent => ids of the records
     * @param array<string, array<int, list<int>>> $owners  filled: alias => id of the row => ids of the records
     *
     * @return list<Row>
     */
    private function fetch(string $alias, string $table, array $parents, bool $counted, array &$owners, ?string $translationType = null): array
    {
        $found = [];
        foreach ($parents as $column => $ids) {
            $sql = 'SELECT ' . $this->schema->select($table) . ' FROM `' . $table . '` WHERE `' . $column . '` IN (:ids)' . ($translationType !== null ? ' AND objecttype = :type' : '');
            foreach ($this->connection->fetchAllAssociative($sql, ['ids' => array_keys($ids)] + ($translationType !== null ? ['type' => $translationType] : []), ['ids' => ArrayParameterType::INTEGER]) as $row) {
                $values = array_map(static fn (mixed $value): ?string => $value === null ? null : (string) $value, $row);
                $key = $this->schema->key($table, $values);
                $belongsTo = $ids[(int) $values[$column]] ?? [];
                $found[$key] ??= ['alias' => $alias, 'table' => $table, 'key' => $key, 'values' => $values, 'owners' => [], 'counted' => $counted];
                $found[$key]['owners'] = array_values(array_unique([...$found[$key]['owners'], ...$belongsTo]));
                if (isset($values['id'])) {
                    $owners[$alias][(int) $values['id']] = $found[$key]['owners'];
                }
            }
        }

        return array_values($found);
    }
}
