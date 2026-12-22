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

namespace Nuevo5\AdminApi\FreeText;

use Shopware\Bundle\AttributeBundle\Service\TableMappingInterface;

/**
 * Tables with free text fields. Names of tables reach SQL only from this fixed list (TableMapping of the
 * AttributeBundle), never from a request.
 *
 * Some tables share their fields: values are copied between them, e.g. from the basket to the order. A field therefore
 * exists in all of them under the same name.
 */
final class FieldTables
{
    /**
     * Values of the articles per language. Not a table of free text fields itself, it only receives copies.
     */
    public const TRANSLATIONS = 's_articles_translations';

    /**
     * Own columns of that table; a free text field must never replace them.
     */
    private const TRANSLATION_COLUMNS = [
        'id', 'articleid', 'languageid', 'name', 'keywords', 'description', 'description_long', 'description_clear', 'shippingtime',
    ];

    private const GROUPS = [
        'articles' => [
            's_articles_attributes', 's_articles_prices_attributes', 's_articles_img_attributes', 's_articles_downloads_attributes',
            's_articles_information_attributes', 's_articles_esd_attributes', 's_articles_notification_attributes',
        ],
        'catalog' => [
            's_categories_attributes', 's_articles_supplier_attributes', 's_filter_attributes', 's_filter_options_attributes',
            's_filter_values_attributes', 's_article_configurator_groups_attributes', 's_article_configurator_options_attributes',
            's_article_configurator_templates_attributes', 's_article_configurator_template_prices_attributes', 's_product_streams_attributes',
        ],
        'customers' => [
            's_user_attributes', 's_user_addresses_attributes', 's_core_customergroups_attributes', 's_customer_streams_attributes',
        ],
        'orders' => [
            's_order_attributes', 's_order_details_attributes', 's_order_basket_attributes', 's_order_billingaddress_attributes',
            's_order_shippingaddress_attributes', 's_order_documents_attributes',
        ],
        'content' => [
            's_cms_static_attributes', 's_blog_attributes', 's_emotion_attributes', 's_cms_support_attributes', 's_media_attributes',
            's_emarketing_banners_attributes', 's_emarketing_vouchers_attributes', 's_emarketing_partner_attributes', 's_export_attributes',
        ],
        'settings' => [
            's_core_shops_attributes', 's_core_paymentmeans_attributes', 's_premium_dispatch_attributes', 's_core_countries_attributes',
            's_core_countries_states_attributes', 's_core_config_mails_attributes', 's_core_auth_attributes',
        ],
    ];

    public function __construct(private readonly TableMappingInterface $mapping)
    {
    }

    /**
     * Tables whose fields can be managed, in the order of the page; tables this class does not know come last.
     *
     * @return array<string, string> table => group
     */
    public function all(): array
    {
        $known = array_map(strval(...), array_keys($this->mapping->getAttributeTables()));
        $tables = [];
        foreach (self::GROUPS as $group => $names) {
            foreach (array_intersect($names, $known) as $name) {
                $tables[$name] = $group;
            }
        }
        foreach ($known as $name) {
            $tables[$name] ??= 'other';
        }

        return $tables;
    }

    public function exists(string $table): bool
    {
        return isset($this->all()[$table]);
    }

    /**
     * Other tables that share the fields of a table, also s_articles_translations.
     *
     * @return list<string>
     */
    public function depending(string $table): array
    {
        return array_values(array_map(strval(...), $this->mapping->getDependingTables($table)));
    }

    /**
     * The shared tables that hold fields of their own, i.e. without s_articles_translations.
     *
     * @return list<string>
     */
    public function sharedWith(string $table): array
    {
        return array_values(array_filter($this->depending($table), $this->exists(...)));
    }

    /**
     * Columns that belong to the table and are no free text field: ids and the fixed columns of s_articles_translations.
     */
    public function isFixed(string $table, string $column): bool
    {
        return $table === self::TRANSLATIONS
            ? \in_array(strtolower($column), self::TRANSLATION_COLUMNS, true)
            : $this->mapping->isIdentifierColumn($table, $column);
    }

    /**
     * Free text fields every shop has, e.g. attr1.
     */
    public function isCore(string $table, string $column): bool
    {
        return $table !== self::TRANSLATIONS && $this->mapping->isCoreColumn($table, $column);
    }

    /**
     * Name of the record in the generated model, e.g. "customergroup": a field of this name would replace its methods.
     */
    public function modelName(string $table): ?string
    {
        $model = $this->model($table);

        return $model !== null ? strtolower(basename(str_replace('\\', '/', $model))) : null;
    }

    /**
     * Class of the generated model
     */
    public function model(string $table): ?string
    {
        $model = $table === self::TRANSLATIONS ? '' : (string) $this->mapping->getTableModel($table);

        return $model !== '' ? $model : null;
    }
}
