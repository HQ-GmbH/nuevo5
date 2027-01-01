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
use Nuevo5\AdminApi\Entity\ContentTypes;
use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface;
use Shopware\Components\Model\ModelManager;

/**
 * Finds what refers to records of the demo data, in the whole database and also in tables of plugins:
 *  - columns with an id: COLUMNS names those of the shop, a column of an unknown table counts by its name,
 *  - all text columns: order numbers, names of image files, SEO addresses, and ids where a name says what they are
 *    ("sArticle=5", {"categoryIds":[5]}, a serialized setting, the value of a field that selects a category).
 * What it does not know counts as a reference rather than not. Left out is only what LEFT_OUT names.
 *
 * DemoDataReferencesTest compares the lists with the database: a new column has to be added to one of them.
 *
 * @phpstan-import-type Row from DemoDataStructure
 *
 * @phpstan-type Reference array{from: list<string>, to: string, table: string, column: string, label: string|null}
 */
class DemoDataReferences
{
    /**
     * Columns with the id of a record. Those that name the record their row belongs to are in DemoDataStructure.
     */
    public const COLUMNS = [
        's_articles.supplierID' => DemoDataStructure::MANUFACTURER,
        's_articles.filtergroupID' => DemoDataStructure::PROPERTY_SET,
        's_articles.configurator_set_id' => DemoDataStructure::CONFIGURATOR_SET,
        's_articles_categories.categoryID' => DemoDataStructure::CATEGORY,
        's_articles_categories_seo.category_id' => DemoDataStructure::CATEGORY,
        's_articles_relationships.relatedarticle' => DemoDataStructure::ARTICLE,
        's_articles_similar.relatedarticle' => DemoDataStructure::ARTICLE,
        's_articles_img.media_id' => DemoDataStructure::MEDIA,
        's_article_img_mapping_rules.option_id' => DemoDataStructure::CONFIGURATOR_OPTION,
        's_article_configurator_option_relations.option_id' => DemoDataStructure::CONFIGURATOR_OPTION,
        's_article_configurator_options.group_id' => DemoDataStructure::CONFIGURATOR_GROUP,
        's_article_configurator_options.media_id' => DemoDataStructure::MEDIA,
        's_article_configurator_set_group_relations.group_id' => DemoDataStructure::CONFIGURATOR_GROUP,
        's_article_configurator_set_option_relations.option_id' => DemoDataStructure::CONFIGURATOR_OPTION,
        's_article_configurator_dependencies.parent_id' => DemoDataStructure::CONFIGURATOR_OPTION,
        's_article_configurator_dependencies.child_id' => DemoDataStructure::CONFIGURATOR_OPTION,
        's_filter_articles.valueID' => DemoDataStructure::PROPERTY_VALUE,
        's_filter_values.optionID' => DemoDataStructure::PROPERTY,
        's_filter_values.media_id' => DemoDataStructure::MEDIA,
        's_blog.category_id' => DemoDataStructure::CATEGORY,
        's_blog_assigned_articles.article_id' => DemoDataStructure::ARTICLE,
        's_blog_media.media_id' => DemoDataStructure::MEDIA,
        's_categories.parent' => DemoDataStructure::CATEGORY,
        's_categories.mediaID' => DemoDataStructure::MEDIA,
        's_categories_manual_sorting.product_id' => DemoDataStructure::ARTICLE,
        's_core_config_mails_attachments.mediaID' => DemoDataStructure::MEDIA,
        's_core_shops.category_id' => DemoDataStructure::CATEGORY,
        's_emarketing_banners.categoryID' => DemoDataStructure::CATEGORY,
        's_emarketing_vouchers.bindtosupplier' => DemoDataStructure::MANUFACTURER,
        's_emotion.parent_id' => DemoDataStructure::EMOTION,
        's_emotion_categories.category_id' => DemoDataStructure::CATEGORY,
        's_export.categoryID' => DemoDataStructure::CATEGORY,
        's_export_articles.articleID' => DemoDataStructure::ARTICLE,
        's_export_categories.categoryID' => DemoDataStructure::CATEGORY,
        's_export_suppliers.supplierID' => DemoDataStructure::MANUFACTURER,
        's_media_association.mediaID' => DemoDataStructure::MEDIA,
        's_plugin_recommendations.categoryID' => DemoDataStructure::CATEGORY,
        's_premium_dispatch_categories.categoryID' => DemoDataStructure::CATEGORY,
        's_product_streams_articles.article_id' => DemoDataStructure::ARTICLE,
        's_product_streams_selection.article_id' => DemoDataStructure::ARTICLE,
    ];

    /**
     * Columns whose name sounds like a reference and that are none
     */
    public const NO_REFERENCE = [
        'the record itself' => [
            's_articles.main_detail_id', 's_articles_img.parent_id', 's_articles_prices.articleID', 's_articles_esd.articledetailsID',
            's_emotion_element_value.emotionID', 's_emotion_element_viewports.emotionID',
        ],
        'records the demo data do not create' => [
            's_articles.pricegroupID', 's_articles_avoid_customergroups.customergroupID', 's_campaigns_articles.parentID', 's_campaigns_banner.parentID', 's_campaigns_html.parentID',
            's_campaigns_links.parentID', 's_categories_avoid_customergroups.customergroupID', 's_cms_static.parentID', 's_core_auth_roles.parentID',
            's_core_config_values.element_id', 's_core_customergroups_attributes.customerGroupID', 's_core_customergroups_discounts.groupID', 's_core_engine_elements.groupID',
            's_core_menu.parent', 's_core_plugin_categories.parent_id', 's_core_pricegroups_discounts.customergroupID', 's_core_pricegroups_discounts.groupID', 's_core_shop_pages.group_id',
            's_core_shops.customer_group_id', 's_core_tax_rules.customer_groupID', 's_core_tax_rules.groupID', 's_core_templates.parent_id',
            's_core_templates_config_values.element_id', 's_crontab.elementID', 's_emarketing_banners_attributes.bannerID', 's_export.customergroupID', 's_media_album.parentID', 's_media_association.targetID',
            's_nuevo5_system_check_acknowledgements.entity_id', 's_premium_dispatch.customergroupID',
        ],
        'found by the type of the translation' => ['s_core_translations.objectkey'],
        'numbers and switches' => [
            's_categories.blog', 's_categories.hidefilter', 's_core_templates.emotion', 's_emotion.article_height', 's_export.active_filter', 's_export.count_articles',
            's_export.count_filter', 's_export.image_filter', 's_export.instock_filter', 's_export.price_filter', 's_export.stockmin_filter', 's_export.variant_export', 's_filter_options.filterable',
            's_core_engine_elements.variantable', 's_core_engine_groups.variantable', 's_filter_values.numeric_value', 's_emarketing_vouchers.value', 's_premium_shippingcosts.value',
            's_search_custom_facet.display_in_categories', 's_search_custom_sorting.display_in_categories',
        ],
    ];

    /**
     * Tables and columns that are not searched: what is there does not need the demo data ("*" stands for any
     * characters)
     */
    public const LEFT_OUT = [
        'example values of the last mail' => ['s_core_config_mails.context'],
        'orders, baskets and customers; ordered articles are decided on their own' => [
            's_order', 's_order_*', 's_user', 's_user_*', 's_articles_notification', 's_articles_notification_attributes', 's_customer_search_index', 's_customer_streams_mapping', 's_mail_log', 's_mail_log_*',
            's_campaigns_logs', 's_campaigns_mailaddresses', 's_campaigns_maildata', 's_core_optin', 's_nuevo5_withdrawal', 's_nuevo5_e_invoice', 's_nuevo5_datev_*', 's_nuevo5_review_token_used',
        ],
        'statistics' => ['s_statistics_*', 's_emarketing_lastarticles', 's_emarketing_referer', 's_emarketing_banners_statistics', 's_emarketing_tellafriend', 's_benchmark_config', 's_nuevo5_not_found'],
        'written by the shop from the records themselves' => [
            's_articles_also_bought_ro', 's_articles_categories_ro', 's_articles_similar_shown_ro', 's_articles_top_seller_ro', 's_articles_translations', 's_core_rewrite_urls', 's_search_index', 's_search_keywords',
            's_es_backend_backlog', 's_es_backlog', 's_nuevo5_price_history', 's_nuevo5_missing_media', 's_sitemap_exclude',
        ],
        'logs, sessions and runs that are over or hold their own copy' => [
            's_core_log', 's_core_sessions', 's_core_sessions_backend', 's_multi_edit_backup', 's_multi_edit_queue', 's_multi_edit_queue_articles', 's_nuevo5_*_runs', 's_nuevo5_*_run_items', 's_nuevo5_article_mass_edit_items',
            's_nuevo5_category_copy_entries', 's_nuevo5_cron_alert_problems', 's_nuevo5_list_exports', 's_nuevo5_newsletter_deliveries', 's_nuevo5_order_batch_items',
            's_nuevo5_system_check_results', 's_nuevo5_update_history', 's_nuevo5_webhook_*', DemoDataRecords::TABLE,
        ],
        'delivered with the shop, settings of the operator are elsewhere' => [
            's_attribute_configuration', 's_core_config_elements', 's_core_config_element_translations', 's_core_config_forms', 's_core_config_form_translations', 's_core_plugins', 's_core_licenses', 's_library_component',
            's_library_component_field', 's_plugin_schema_version', 's_schema_version', 's_core_templates_config_elements', 's_core_templates_config_layout',
        ],
    ];

    /**
     * Table of the using record => type in the API; others by the record they belong to, otherwise by their name
     */
    private const TYPES = [
        's_billing_template' => 'document-template',
        's_cms_static' => 'shop-page',
        's_cms_support' => 'form',
        's_cms_support_fields' => 'form',
        's_core_config_mails' => 'mail-template',
        's_core_config_mails_attachments' => 'mail-template',
        's_core_config_values' => 'setting',
        's_core_documents_box' => 'document-type',
        's_core_paymentmeans' => 'payment-method',
        's_core_rulesets' => 'risk-rule',
        's_core_shops' => 'shop',
        's_core_translations' => 'translation',
        's_customer_streams' => 'customer-stream',
        's_emarketing_banners' => 'banner',
        's_emarketing_vouchers' => 'voucher',
        's_nuevo5_article_filter_templates' => 'article-filter-template',
        's_nuevo5_article_import_templates' => 'article-import-template',
        's_search_custom_facet' => 'facet',
        's_search_custom_sorting' => 'sorting',
    ];

    private const TYPES_BY_PREFIX = ['s_campaigns_' => 'newsletter', 's_emotion' => 'emotion', 's_export' => 'product-export', 's_premium_dispatch' => 'shipping-method', 's_product_streams' => 'product-stream'];

    /**
     * What a name says about the ids it stands for: end of the name in lower case without "_" and "-" => tables
     */
    private const NAMES = [
        '(articles?|products?|artikel)(ids?|list|selection)?' => [DemoDataStructure::ARTICLE],
        '((article|product)?variants?|(article|product)details?|detailsids?|detailids?)(ids?)?' => [DemoDataStructure::VARIANT],
        '(categor(y|ies)|kategorien?)(ids?|list|selection)?|articlesfrom' => [DemoDataStructure::CATEGORY],
        '(suppliers?|manufacturers?|hersteller)(ids?|list|selection)?' => [DemoDataStructure::MANUFACTURER],
        'blog(articles?|entr(y|ies)|posts?)?(ids?|list|selection)|blog(articles?|entr(y|ies)|posts?)' => [DemoDataStructure::BLOG_POST],
        '(emotions?|shoppingworlds?)(ids?|list|selection)?' => [DemoDataStructure::EMOTION],
        'media(ids?|list|selection)?|(image|picture|thumbnail)ids?' => [DemoDataStructure::MEDIA],
        '(filter|property)(groups?|sets?)(ids?)?' => [DemoDataStructure::PROPERTY_SET, DemoDataStructure::PROPERTY],
        '(filter|property)options?(ids?)?' => [DemoDataStructure::PROPERTY],
        '(filter|property)?values?ids?|(filter|property)values?|filterproperties' => [DemoDataStructure::PROPERTY_VALUE],
        'configurator(groups?)(ids?)?' => [DemoDataStructure::CONFIGURATOR_GROUP],
        'configurator(options?)(ids?)?|options?ids?' => [DemoDataStructure::CONFIGURATOR_OPTION, DemoDataStructure::PROPERTY],
        'configurator(sets?)(ids?)?' => [DemoDataStructure::CONFIGURATOR_SET],
    ];

    /**
     * Name from NAMES => table, for free text fields that select records of a model
     */
    private const ENTITY_NAMES = [
        'article' => DemoDataStructure::ARTICLE,
        'variant' => DemoDataStructure::VARIANT,
        'category' => DemoDataStructure::CATEGORY,
        'manufacturer' => DemoDataStructure::MANUFACTURER,
        'blogarticle' => DemoDataStructure::BLOG_POST,
        'emotion' => DemoDataStructure::EMOTION,
        'media' => DemoDataStructure::MEDIA,
        'propertyset' => DemoDataStructure::PROPERTY_SET,
        'propertyoption' => DemoDataStructure::PROPERTY,
        'propertyvalue' => DemoDataStructure::PROPERTY_VALUE,
        'configuratorgroup' => DemoDataStructure::CONFIGURATOR_GROUP,
        'configuratoroption' => DemoDataStructure::CONFIGURATOR_OPTION,
    ];

    /**
     * Columns whose content another column explains
     */
    private const EXPLAINED = [
        's_core_rulesets.value1' => 'u.rule1',
        's_core_rulesets.value2' => 'u.rule2',
        's_core_config_values.value' => '(SELECT e.name FROM s_core_config_elements e WHERE e.id = u.element_id)',
        's_core_templates_config_values.value' => '(SELECT e.name FROM s_core_templates_config_elements e WHERE e.id = u.element_id)',
        's_emotion_element_value.value' => "(SELECT CONCAT(f.name, ' ', f.x_type) FROM s_library_component_field f WHERE f.id = u.fieldID)",
        's_emotion.replacement' => "'emotion'",
    ];

    /**
     * Table => condition: only the texts the operator has changed, not the thousands the shop and plugins bring along
     */
    private const ONLY = ['s_core_snippets' => 'u.dirty = 1'];

    /**
     * Short names of parameters in links of the shop
     */
    private const PARAMETERS = ['c' => DemoDataStructure::CATEGORY, 's' => DemoDataStructure::MANUFACTURER, 'f' => DemoDataStructure::PROPERTY_VALUE];

    /**
     * One of these is in every text in which a name explains an id
     */
    private const WORDS = [
        'artic', 'artikel', 'product', 'variant', 'detail', 'categ', 'kateg', 'suppl', 'manufact', 'herstell', 'blog', 'emotion', 'shoppingworld', 'media', 'image', 'picture', 'thumbnail', 'filter', 'propert', 'value', 'option',
        'configurator', '?c=', '&c=', ';c=', '?s=', '&s=', ';s=', '?f=', '&f=', ';f=',
    ];

    /**
     * @var array<string, array<int, list<string>>> table => id => records
     */
    private array $ids = [];

    /**
     * @var array<string, string> lower case: order number or file name => record
     */
    private array $words = [];

    /**
     * @var array<string, list<string>> lower case: SEO address => records
     */
    private array $addresses = [];

    private ?string $addressPattern = null;

    /**
     * @var array<string, array<string, list<string>>> table => key of the row => records it belongs to
     */
    private array $owners = [];

    /**
     * @var array<string, list<string>> column of a free text field => tables, for its translations
     */
    private array $translatedFields = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly DemoDataSchema $schema,
        private readonly ContentTypes $contentTypes,
        private readonly ModelManager $models,
    ) {
    }

    /**
     * @param array<string, list<Row>> $rows rows of the records by the table of the records
     *
     * @return list<Reference> "from": records the referring row belongs to, empty for a row of the operator; "to": record
     */
    public function find(array $rows): array
    {
        $this->read($rows);
        $found = [];
        foreach ([...self::COLUMNS, ...$this->unknownColumns()] as $name => $targets) {
            [$table, $column] = explode('.', $name, 2);
            foreach ((array) $targets as $target) {
                array_push($found, ...$this->inColumn($table, $column, $target));
            }
        }
        $fields = $this->freeTextFields();
        $explained = $this->explained($fields);
        foreach (array_keys($this->schema->tables()) as $table) {
            if (!self::isLeftOut($table)) {
                array_push($found, ...$this->inTexts($table, $explained[$table] ?? [], $fields[$table] ?? []));
            }
        }

        return $found;
    }

    /**
     * Type of the records in a table, for the reason why something stays.
     */
    public static function type(string $table): ?string
    {
        foreach (self::TYPES_BY_PREFIX as $prefix => $type) {
            if (str_starts_with($table, $prefix)) {
                return $type;
            }
        }

        return self::TYPES[$table] ?? DemoDataStructure::rowTypes()[$table] ?? null;
    }

    public static function isLeftOut(string $table): bool
    {
        foreach (self::LEFT_OUT as $patterns) {
            foreach ($patterns as $pattern) {
                if (fnmatch($pattern, $table)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Columns with numbers that no list names, e.g. of a plugin.
     *
     * @return array<string, list<string>> "table.column" => tables its name points to
     */
    public function unknownColumns(): array
    {
        $known = [...array_keys(self::COLUMNS), ...array_merge(...array_values(self::NO_REFERENCE)), ...DemoDataStructure::keys()];
        $unknown = [];
        foreach ($this->schema->tables() as $table => $columns) {
            if (self::isLeftOut($table)) {
                continue;
            }
            foreach ($columns as $column => ['type' => $type]) {
                if (str_contains($type, 'int') && !\in_array($table . '.' . $column, $known, true) && ($targets = self::targets($column)) !== []) {
                    $unknown[$table . '.' . $column] = $targets;
                }
            }
        }

        return $unknown;
    }

    /**
     * @param array<string, list<Row>> $rows
     */
    private function read(array $rows): void
    {
        $this->ids = $this->words = $this->addresses = $this->owners = [];
        foreach ($rows as $root => $records) {
            foreach ($records as $row) {
                $owners = array_map(static fn (int $id): string => $root . ':' . $id, $row['owners']);
                $this->owners[$row['table']][$row['key']] = array_values(array_unique([...($this->owners[$row['table']][$row['key']] ?? []), ...$owners]));
                if (isset($row['values']['id']) && ($row['alias'] === $root || $row['alias'] === DemoDataStructure::VARIANT)) {
                    $this->ids[$row['table']][(int) $row['values']['id']] = $owners;
                }
                $word = match ($row['alias']) {
                    DemoDataStructure::VARIANT => $row['values']['ordernumber'],
                    DemoDataStructure::MEDIA => pathinfo((string) $row['values']['path'], \PATHINFO_FILENAME),
                    default => null,
                };
                if ($word !== null && $word !== '') {
                    $this->words[mb_strtolower($word)] = $owners[0];
                }
            }
        }
        foreach ([
            DemoDataStructure::ARTICLE => 'sViewport=detail&sArticle=',
            DemoDataStructure::CATEGORY => 'sViewport=%&sCategory=',
            DemoDataStructure::MANUFACTURER => 'sViewport=listing&sAction=manufacturer&sSupplier=',
            DemoDataStructure::BLOG_POST => 'sViewport=blog&%&blogArticle=',
            DemoDataStructure::EMOTION => 'sViewport=campaign&emotionId=',
        ] as $table => $target) {
            foreach ($this->ids[$table] ?? [] as $id => $records) {
                foreach ($this->connection->fetchFirstColumn('SELECT DISTINCT path FROM s_core_rewrite_urls WHERE org_path LIKE ?', [$target . $id]) as $path) {
                    $path = mb_strtolower(trim((string) $path, '/'));
                    if ($path !== '') {
                        $this->addresses[$path] = array_values(array_unique([...($this->addresses[$path] ?? []), ...$records]));
                    }
                }
            }
        }
        $this->addressPattern = $this->buildAddressPattern();
    }

    /**
     * Within a link, or the whole text if it has more than one part: "garten" alone is a word.
     */
    private function buildAddressPattern(): ?string
    {
        $all = array_map(strval(...), array_keys($this->addresses));
        // The longest first: the one of an article begins with that of its category
        usort($all, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));
        $quote = static fn (array $addresses): string => implode('|', array_map(static fn (string $address): string => preg_quote($address, '~'), $addresses));
        $long = array_values(array_filter($all, static fn (string $address): bool => str_contains($address, '/')));

        return $all === [] ? null : '~(?|(?<=["\'/])(' . $quote($all) . ')' . ($long === [] ? '' : '|^(' . $quote($long) . ')') . ')/?(?=$|[?#"\'\s<])~';
    }

    /**
     * @return list<Reference>
     */
    private function inColumn(string $table, string $column, string $target): array
    {
        $ids = array_keys($this->ids[$target] ?? []);
        if ($ids === [] || !isset($this->schema->tables()[$table][$column])) {
            return [];
        }
        $found = [];
        $sql = 'SELECT ' . $this->keyColumns($table) . '`' . $column . '` AS `n5_value` FROM `' . $table . '` WHERE `' . $column . '` IN (?)';
        // As text: some of these columns are one, and a number compared with a text does not use the index
        foreach ($this->connection->iterateAssociative($sql, [array_map(strval(...), $ids)], [ArrayParameterType::STRING]) as $row) {
            array_push($found, ...$this->references($table, $column, $row, $this->ids[$target][(int) $row['n5_value']] ?? [], null));
        }

        return $found;
    }

    /**
     * @param array<string, string> $explained column => SQL that explains the content
     * @param array<string, string> $labels    column => name of the free text field
     *
     * @return list<Reference>
     */
    private function inTexts(string $table, array $explained, array $labels): array
    {
        $texts = array_filter($this->schema->texts($table), static fn (string $column): bool => !self::isLeftOut($table . '.' . $column), \ARRAY_FILTER_USE_KEY);
        if ($texts === [] || $this->ids === []) {
            return [];
        }
        $select = [];
        $conditions = [];
        foreach (array_keys($texts) as $number => $column) {
            $select[] = $texts[$column] . ' AS `n5_text_' . $number . '`, ' . ($explained[$column] ?? $this->connection->quote($column)) . ' AS `n5_name_' . $number . '`';
            if (isset($explained[$column]) || self::targets($column) !== []) {
                $conditions[] = $texts[$column] . " <> ''";
            }
        }
        // All columns at once, only to fetch fewer rows; inText() decides. LIKE, because MySQL stops a long REGEXP with an error
        foreach ([...self::WORDS, ...$this->beginnings()] as $word) {
            $conditions[] = 'CONCAT_WS(' . $this->connection->quote(' ') . ', ' . implode(', ', $texts) . ') LIKE ' . $this->connection->quote('%' . addcslashes($word, '\\%_') . '%');
        }
        $found = [];
        $columns = array_keys($texts);
        foreach ($this->connection->iterateAssociative('SELECT ' . $this->keyColumns($table, 'u.') . implode(', ', $select) . ' FROM `' . $table . '` u WHERE ' . (self::ONLY[$table] ?? '1 = 1') . ' AND (' . implode(' OR ', $conditions) . ')') as $row) {
            foreach ($columns as $index => $column) {
                $text = (string) $row['n5_text_' . $index];
                $targets = [];
                foreach (explode(' ', (string) $row['n5_name_' . $index]) as $name) {
                    array_push($targets, ...self::targets($name));
                }
                $records = $text === '' ? [] : array_keys($this->inText($text, $targets));
                array_push($found, ...$this->references($table, $column, $row, $records, $labels[$column] ?? null));
            }
        }

        return $found;
    }

    /**
     * What order numbers, file names and addresses begin with. Of an address only the last part: the slashes can be escaped.
     *
     * @return list<string>
     */
    private function beginnings(): array
    {
        $beginnings = [];
        foreach ([...array_keys($this->words), ...array_map(static fn (int|string $address): string => basename((string) $address), array_keys($this->addresses))] as $word) {
            $word = (string) $word;
            $start = mb_substr($word, 0, 3);
            $common = $beginnings[$start] ?? $word;
            while (!str_starts_with($word, $common)) {
                $common = mb_substr($common, 0, -1);
            }
            $beginnings[$start] = $common;
        }

        return array_values($beginnings);
    }

    /**
     * @param list<string> $targets tables whose ids the text can hold
     *
     * @return array<string, true> records
     */
    private function inText(string $text, array $targets): array
    {
        $found = [];
        $plain = mb_strtolower(str_replace('\\/', '/', $text));
        if ($this->words !== [] && preg_match_all('~[a-z0-9][a-z0-9.-]*~', $plain, $matches) > 0) {
            foreach ($matches[0] as $word) {
                // The end of a sentence, the ending of a file
                foreach ([rtrim($word, '.-'), (string) preg_replace('~\.[a-z0-9]+$~', '', $word)] as $name) {
                    if (isset($this->words[$name])) {
                        $found[$this->words[$name]] = true;
                    }
                }
            }
        }
        if ($this->addressPattern !== null && preg_match_all($this->addressPattern, $plain, $matches) > 0) {
            foreach ($matches[1] as $address) {
                $found += array_fill_keys($this->addresses[$address], true);
            }
        }

        return $found + $this->inValue($text, $targets);
    }

    /**
     * Ids in a value, in the way the shop stores them: a number, a list, JSON, serialized, a link or SQL.
     *
     * @param list<string> $targets
     *
     * @return array<string, true> records
     */
    private function inValue(mixed $value, array $targets, int $depth = 0): array
    {
        if (\is_int($value) || \is_float($value) || (\is_string($value) && preg_match('~^[\s|,;]*\d[\d\s|,;]*$~D', $value) === 1)) {
            return $this->records((string) $value, $targets);
        }
        if (\is_string($value)) {
            $data = null;
            if (preg_match('~^\s*[\[{"]~', $value) === 1) {
                $data = json_decode($value, true);
            } elseif (preg_match('~^(?:[aO]:\d+:|[sid]:)~', $value) === 1) {
                $data = @unserialize($value, ['allowed_classes' => false]);
            }

            return ($data === null || $data === false || $depth > 20 ? [] : $this->inValue($data, $targets, $depth + 1)) + $this->inLinks($value);
        }
        if (\is_object($value)) {
            $value = (array) $value;
        }
        if (!\is_array($value) || $depth > 20) {
            return [];
        }
        $found = [];
        // {"key": "category_selection", "value": "5"}
        foreach (['key', 'name', 'fieldName'] as $name) {
            if (isset($value[$name], $value['value']) && \is_string($value[$name])) {
                $found += $this->inValue($value['value'], self::targets($value[$name]), $depth + 1);
            }
        }
        foreach ($value as $key => $entry) {
            $own = match (true) {
                \is_int($key) || $key === 'id' => $targets,
                str_starts_with($key, '__attribute_') => $this->translatedFields[substr($key, 12)] ?? [],
                default => self::targets($key),
            };
            $found += $this->inValue($entry, $own, $depth + 1);
            if (\is_string($key)) {
                $found += $this->inLinks($key);
            }
        }

        return $found;
    }

    /**
     * @return array<string, true> records
     */
    private function inLinks(string $text): array
    {
        $found = [];
        // sArticle=5, sArticle,5, /sArticle/5, {url sArticle=$id} has no id, a.supplierID IN (5, 6), "categoryIds":[5]
        preg_match_all('~([A-Za-z_]*(?:[a-z]_?I[Dd]s?|_ids?)|s[A-Z][A-Za-z]+|blogArticle)["\'`\]\\\\]{0,3}\s*(?:=|:|/|,|IN\s*\()\s*[\[("\'\\\\]{0,3}(\d+(?:\s*[,|]\s*\d+)*)~', $text, $matches, \PREG_SET_ORDER);
        foreach ($matches as [, $name, $ids]) {
            $found += $this->records($ids, self::targets($name));
        }
        preg_match_all('~[?&;]([csf])=([\d|]+(?:%7C\d+)*)~i', $text, $matches, \PREG_SET_ORDER);
        foreach ($matches as [, $name, $ids]) {
            $found += $this->records(str_ireplace('%7C', '|', $ids), [self::PARAMETERS[strtolower($name)]]);
        }

        return $found;
    }

    /**
     * @param list<string> $targets
     *
     * @return array<string, true>
     */
    private function records(string $ids, array $targets): array
    {
        $found = [];
        foreach ($targets === [] ? [] : (preg_split('~\D+~', $ids, -1, \PREG_SPLIT_NO_EMPTY) ?: []) as $id) {
            foreach ($targets as $target) {
                $found += array_fill_keys($this->ids[$target][(int) $id] ?? [], true);
            }
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $records
     *
     * @return list<Reference>
     */
    private function references(string $table, string $column, array $row, array $records, ?string $label): array
    {
        $from = $this->owners[$table][$this->schema->key($table, $row)] ?? [];

        return array_map(
            static fn (string $to): array => ['from' => $from, 'to' => $to, 'table' => $table, 'column' => $column, 'label' => $label],
            array_values(array_diff($records, $from))
        );
    }

    /**
     * @return list<string> tables
     */
    private static function targets(string $name): array
    {
        $name = str_replace(['_', '-'], '', strtolower($name));
        $targets = [];
        foreach (self::NAMES as $pattern => $tables) {
            if ($name !== '' && preg_match('~(?:' . $pattern . ')$~D', $name) === 1) {
                array_push($targets, ...$tables);
            }
        }

        return array_values(array_unique($targets));
    }

    /**
     * @param array<string, array<string, string>> $fields
     *
     * @return array<string, array<string, string>> table => column => SQL that explains the content
     */
    private function explained(array $fields): array
    {
        $explained = [];
        $this->translatedFields = [];
        foreach (self::EXPLAINED as $name => $sql) {
            [$table, $column] = explode('.', $name, 2);
            $explained[$table][$column] = $sql;
        }
        foreach ($this->connection->fetchAllAssociative('SELECT table_name AS source, column_name AS field, entity FROM s_attribute_configuration WHERE entity <> ?', ['']) as $row) {
            $class = ltrim((string) $row['entity'], '\\');
            if (isset($fields[(string) $row['source']][(string) $row['field']]) && class_exists($class) && !$this->models->getMetadataFactory()->isTransient($class)) {
                $name = array_search($this->models->getClassMetadata($class)->getTableName(), self::ENTITY_NAMES, true);
                $explained[(string) $row['source']][(string) $row['field']] = $this->connection->quote((string) $name);
                $this->translatedFields[(string) $row['field']] = array_merge($this->translatedFields[(string) $row['field']] ?? [], self::targets((string) $name));
            }
        }
        foreach ($this->contentTypes->all() as $type) {
            foreach ($type->getFields() as $field) {
                $explained[trim(ContentTypes::table($type), '`')][$field->getName()] = $this->connection->quote((string) preg_replace('/-(?:field|grid)$/', '', strtolower($field->getTypeName())));
            }
        }

        return $explained;
    }

    /**
     * Names of free text fields that select records.
     *
     * @return array<string, array<string, string>> table => column => name
     */
    private function freeTextFields(): array
    {
        $fields = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT table_name AS source, column_name AS field, label FROM s_attribute_configuration WHERE column_type IN (?)',
            [[TypeMappingInterface::TYPE_SINGLE_SELECTION, TypeMappingInterface::TYPE_MULTI_SELECTION]],
            [ArrayParameterType::STRING]
        ) as $row) {
            $fields[(string) $row['source']][(string) $row['field']] = (string) $row['label'] !== '' ? (string) $row['label'] : (string) $row['field'];
        }

        return $fields;
    }

    private function keyColumns(string $table, string $alias = ''): string
    {
        return implode('', array_map(static fn (string $column): string => $alias . '`' . $column . '`, ', $this->schema->primaryKey($table)));
    }
}
