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

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Category\CategoryTree;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\Components\Acl\EntityAccess;
use Shopware_Components_Snippet_Manager;

/**
 * Entity types of the core (docs/admin-api/shared-records.md). The rights are those of the entity search of the
 * Ext JS backend (EntityAccess), with two exceptions: media need "mediamanager:read" like all media routes, and
 * filters and sortings may also be read with "category:read", because the category page selects them.
 *
 * @phpstan-import-type Rights from EntityAccess
 */
final class CoreEntityTypes implements EntityTypeProvider
{
    private const MODELS = 'Shopware\\Models\\';

    private const SNIPPETS = 'backend/shared_records/main';

    public function __construct(
        private readonly Connection $connection,
        private readonly CategoryTree $categories,
        private readonly MediaLibrary $media,
        private readonly Shopware_Components_Snippet_Manager $snippets,
    ) {
    }

    public function types(): iterable
    {
        yield from $this->catalog();
        yield from $this->customersAndOrders();
        yield from $this->baseData();
        yield from $this->contents();
    }

    /**
     * @return iterable<EntityType>
     */
    private function catalog(): iterable
    {
        $active = ['active' => new EntityFilter(EntityFilter::BOOLEAN, 'e.active = :value')];

        yield $this->type('article', 'Article\\Article',
            's_articles e LEFT JOIN s_articles_details d ON d.id = e.main_detail_id LEFT JOIN s_articles_supplier s ON s.id = e.supplierID',
            'e.name',
            description: "CONCAT_WS(' · ', NULLIF(d.ordernumber, ''), NULLIF(s.name, ''))",
            active: 'e.active',
            number: 'd.ordernumber',
            search: ['e.name'],
            filters: $active,
            // Fields may contain the number of any variant
            numberSource: [
                'from' => 's_articles_details n INNER JOIN s_articles e ON e.id = n.articleID LEFT JOIN s_articles_details d ON d.id = e.main_detail_id LEFT JOIN s_articles_supplier s ON s.id = e.supplierID',
                'number' => 'n.ordernumber',
            ],
            finish: function (array $rows): array {
                $images = $this->articleImages(array_map(static fn (array $row): int => (int) $row['id'], $rows));

                return array_map(static fn (array $row): array => ['image' => $images[(int) $row['id']] ?? null] + $row, $rows);
            },
        );
        yield $this->type('variant', 'Article\\Detail',
            's_articles_details e INNER JOIN s_articles a ON a.id = e.articleID',
            'a.name',
            description: 'e.ordernumber',
            active: 'e.active',
            number: 'e.ordernumber',
            search: ['a.name'],
            filters: $active + ['articleId' => new EntityFilter(EntityFilter::INTEGER, 'e.articleID = :value')],
            finish: $this->finishVariants(...),
        );
        yield $this->type('category', 'Category\\Category',
            's_categories e',
            'e.description',
            active: 'e.active',
            search: ['e.description'],
            filters: $active + [
                'blog' => new EntityFilter(EntityFilter::BOOLEAN, 'e.blog = :value'),
                'shopId' => new EntityFilter(EntityFilter::INTEGER, "EXISTS (SELECT 1 FROM s_core_shops shop LEFT JOIN s_core_shops main ON main.id = shop.main_id WHERE shop.id = :value AND (e.id = COALESCE(shop.category_id, main.category_id) OR e.path LIKE CONCAT('%|', COALESCE(shop.category_id, main.category_id), '|%')))"),
            ],
            searchOnly: 'e.parent IS NOT NULL',
            searchId: true,
            finish: $this->finishCategories(...),
        );
        yield $this->type('manufacturer', 'Article\\Supplier', 's_articles_supplier e', 'e.name', search: ['e.name']);
        yield $this->type('product-stream', 'ProductStream\\ProductStream', 's_product_streams e', 'e.name',
            search: ['e.name'],
            filters: ['type' => new EntityFilter(EntityFilter::INTEGER, 'e.type = :value')],
        );
        yield $this->type('property-set', 'Property\\Group', 's_filter e', 'e.name', search: ['e.name']);
        yield $this->type('property-group', 'Property\\Option', 's_filter_options e', 'e.name', search: ['e.name']);
        yield $this->type('property-value', 'Property\\Value',
            's_filter_values e LEFT JOIN s_filter_options o ON o.id = e.optionID',
            'e.value',
            description: 'o.name',
            search: ['e.value'],
            filters: ['groupId' => new EntityFilter(EntityFilter::INTEGER, 'e.optionID = :value')],
        );
        yield $this->type('unit', 'Article\\Unit', 's_core_units e', 'e.description', description: 'e.unit', search: ['e.description', 'e.unit']);
        yield $this->type('premium', 'Premium\\Premium',
            's_addon_premiums e LEFT JOIN s_articles_details d ON d.ordernumber = e.ordernumber LEFT JOIN s_articles a ON a.id = d.articleID',
            "COALESCE(NULLIF(a.name, ''), e.ordernumber)",
            description: 'e.ordernumber',
            search: ['a.name', 'e.ordernumber'],
            filters: ['shopId' => new EntityFilter(EntityFilter::INTEGER, 'e.subshopID = :value')],
        );
        yield $this->type('facet', 'Search\\CustomFacet', 's_search_custom_facet e', 'e.name',
            active: 'e.active',
            search: ['e.name'],
            filters: $active,
            rights: [['config', 'read'], ['category', 'read']],
        );
        yield $this->type('sorting', 'Search\\CustomSorting', 's_search_custom_sorting e', 'e.label',
            active: 'e.active',
            search: ['e.label'],
            filters: $active,
            rights: [['config', 'read'], ['category', 'read']],
        );
    }

    /**
     * @return iterable<EntityType>
     */
    private function customersAndOrders(): iterable
    {
        $active = ['active' => new EntityFilter(EntityFilter::BOOLEAN, 'e.active = :value')];

        // The mail address is searched, but not part of the answer
        yield $this->type('customer', 'Customer\\Customer',
            's_user e LEFT JOIN s_user_addresses a ON a.id = e.default_billing_address_id',
            "COALESCE(NULLIF(TRIM(CONCAT_WS(' ', e.firstname, e.lastname)), ''), e.customernumber)",
            description: "CONCAT_WS(' · ', NULLIF(e.customernumber, ''), NULLIF(a.company, ''))",
            active: 'e.active',
            search: ['e.customernumber', 'e.lastname', 'e.firstname', "CONCAT_WS(' ', e.firstname, e.lastname)", 'a.company', 'e.email'],
            filters: $active + ['shopId' => new EntityFilter(EntityFilter::INTEGER, 'e.subshopID = :value')],
        );
        yield $this->type('customer-group', 'Customer\\Group', 's_core_customergroups e', 'e.description',
            description: 'e.groupkey',
            number: 'e.groupkey',
            search: ['e.description'],
        );
        yield $this->type('price-group', 'Price\\Group', 's_core_pricegroups e', 'e.description', search: ['e.description']);
        yield $this->type('customer-stream', 'CustomerStream\\CustomerStream', 's_customer_streams e', 'e.name', search: ['e.name']);
        yield $this->type('order', 'Order\\Order', 's_order e', 'e.ordernumber',
            description: "DATE_FORMAT(e.ordertime, '%Y-%m-%d')",
            number: 'e.ordernumber',
            // Cancelled baskets all have the number 0
            searchOnly: "e.ordernumber <> '0'",
        );
        yield $this->type('order-position', 'Order\\Detail', 's_order_details e', 'e.name',
            description: "CONCAT_WS(' · ', NULLIF(e.ordernumber, ''), NULLIF(e.articleordernumber, ''))",
            search: ['e.name', 'e.ordernumber', 'e.articleordernumber'],
            filters: ['orderId' => new EntityFilter(EntityFilter::INTEGER, 'e.orderID = :value')],
        );
        // The code never leaves the server
        yield $this->type('voucher', 'Voucher\\Voucher', 's_emarketing_vouchers e', 'e.description',
            description: 'e.modus',
            search: ['e.description'],
            filters: ['individual' => new EntityFilter(EntityFilter::BOOLEAN, '(e.modus = 1) = :value')],
            finish: fn (array $rows): array => array_map(fn (array $row): array => [
                'description' => (int) $row['description'] === 1 ? $this->text('voucher_individual', 'Individual codes') : $this->text('voucher_general', 'General code'),
            ] + $row, $rows),
        );
        yield $this->type('partner', 'Partner\\Partner', 's_emarketing_partner e', 'e.company',
            description: 'e.idcode',
            active: 'e.active',
            search: ['e.company', 'e.idcode'],
            filters: $active,
        );
        yield $this->type('user', 'User\\User', 's_core_auth e', "COALESCE(NULLIF(e.name, ''), e.username)",
            description: 'e.username',
            active: 'e.active',
            search: ['e.name', 'e.username'],
            filters: $active,
        );
    }

    /**
     * @return iterable<EntityType>
     */
    private function baseData(): iterable
    {
        $active = ['active' => new EntityFilter(EntityFilter::BOOLEAN, 'e.active = :value')];

        yield $this->type('country', 'Country\\Country', 's_core_countries e', 'e.countryname',
            description: 'e.countryiso',
            active: 'e.active',
            number: 'e.countryiso',
            search: ['e.countryname'],
            filters: $active + ['areaId' => new EntityFilter(EntityFilter::INTEGER, 'e.areaID = :value'), 'allowShipping' => new EntityFilter(EntityFilter::BOOLEAN, 'e.allow_shipping = :value')],
        );
        yield $this->type('country-state', 'Country\\State',
            's_core_countries_states e LEFT JOIN s_core_countries c ON c.id = e.countryID',
            'e.name',
            description: 'c.countryname',
            active: 'e.active',
            search: ['e.name', 'e.shortcode'],
            filters: $active + ['countryId' => new EntityFilter(EntityFilter::INTEGER, 'e.countryID = :value')],
        );
        yield $this->type('country-area', 'Country\\Area', 's_core_countries_areas e', 'e.name', active: 'e.active', search: ['e.name'], filters: $active);
        yield $this->type('currency', 'Shop\\Currency', 's_core_currencies e', 'e.name', description: 'e.currency', number: 'e.currency', search: ['e.name']);
        yield $this->type('locale', 'Shop\\Locale', 's_core_locales e', "CONCAT(e.language, IF(e.territory <> '', CONCAT(' (', e.territory, ')'), ''))",
            description: 'e.locale',
            number: 'e.locale',
            search: ['e.language', 'e.territory'],
        );
        yield $this->type('tax', 'Tax\\Tax', 's_core_tax e', 'e.description',
            description: 'e.tax',
            search: ['e.description'],
            finish: fn (array $rows): array => array_map(fn (array $row): array => [
                'description' => str_replace('.', $this->text('decimal_separator', '.'), rtrim(rtrim(number_format((float) $row['description'], 2, '.', ''), '0'), '.')) . ' %',
            ] + $row, $rows),
        );
        yield $this->type('payment-method', 'Payment\\Payment', 's_core_paymentmeans e', 'e.description',
            description: 'e.name',
            active: 'e.active',
            search: ['e.description', 'e.name'],
            filters: $active,
        );
        yield $this->type('shipping-method', 'Dispatch\\Dispatch', 's_premium_dispatch e', 'e.name', active: 'e.active', search: ['e.name'], filters: $active);
        yield $this->type('holiday', 'Dispatch\\Holiday', 's_premium_holidays e', 'e.name', search: ['e.name']);
        yield $this->type('shop', 'Shop\\Shop',
            's_core_shops e LEFT JOIN s_core_locales l ON l.id = e.locale_id',
            'e.name',
            description: "CONCAT(l.language, IF(l.territory <> '', CONCAT(' (', l.territory, ')'), ''))",
            active: 'e.active',
            search: ['e.name'],
            filters: $active + ['main' => new EntityFilter(EntityFilter::BOOLEAN, 'e.main_id IS NULL', 'e.main_id IS NOT NULL')],
        );
    }

    /**
     * @return iterable<EntityType>
     */
    private function contents(): iterable
    {
        $active = ['active' => new EntityFilter(EntityFilter::BOOLEAN, 'e.active = :value')];

        yield $this->type('blog-article', 'Blog\\Blog', 's_blog e LEFT JOIN s_categories c ON c.id = e.category_id', 'e.title',
            description: 'c.description',
            active: 'e.active',
            search: ['e.title'],
            filters: $active + ['categoryId' => new EntityFilter(EntityFilter::INTEGER, 'e.category_id = :value')],
        );
        yield $this->type('shop-page', 'Site\\Site', 's_cms_static e', 'e.description',
            description: "(SELECT GROUP_CONCAT(g.name ORDER BY g.name SEPARATOR ', ') FROM s_cms_static_groups g WHERE g.`key` <> '' AND CONCAT('|', e.grouping, '|') LIKE CONCAT('%|', g.`key`, '|%'))",
            active: 'e.active',
            search: ['e.description'],
            filters: $active,
        );
        yield $this->type('form', 'Form\\Form', 's_cms_support e', 'e.name', active: 'e.active', search: ['e.name'], filters: $active);
        yield $this->type('emotion', 'Emotion\\Emotion', 's_emotion e', 'e.name',
            description: 'e.is_landingpage',
            active: 'e.active',
            search: ['e.name'],
            filters: $active + [
                'landingPage' => new EntityFilter(EntityFilter::BOOLEAN, 'e.is_landingpage = :value'),
                // Landing page that others for single devices can belong to
                'master' => new EntityFilter(EntityFilter::BOOLEAN, '(e.is_landingpage = 1 AND e.parent_id IS NULL)', 'NOT (e.is_landingpage = 1 AND e.parent_id IS NULL)'),
            ],
            // Copies made for the preview
            searchOnly: 'e.preview_id IS NULL',
            finish: fn (array $rows): array => array_map(fn (array $row): array => [
                'description' => (int) $row['description'] === 1 ? $this->text('emotion_landing_page', 'Landing page') : null,
            ] + $row, $rows),
        );
        yield $this->type('media', 'Media\\Media', 's_media e LEFT JOIN s_media_album a ON a.id = e.albumID', 'e.name',
            description: "CONCAT_WS(' · ', NULLIF(a.name, ''), NULLIF(UPPER(e.extension), ''))",
            search: ['e.name'],
            filters: [
                'albumId' => new EntityFilter(EntityFilter::INTEGER, 'e.albumID = :value'),
                'type' => new EntityFilter(EntityFilter::STRING, 'e.type = :value'),
            ],
            searchOnly: 'e.albumID <> ' . MediaLibrary::TRASH_ALBUM_ID,
            searchOnlyWithoutFilter: 'albumId',
            rights: [['mediamanager', 'read']],
            finish: $this->finishMedia(...),
        );
        yield $this->type('mail-template', 'Mail\\Mail', 's_core_config_mails e', 'e.name',
            search: ['e.name'],
            filters: ['type' => new EntityFilter(EntityFilter::INTEGER, 'e.mailtype = :value')],
        );
        yield $this->type('newsletter', 'Newsletter\\Newsletter', 's_campaigns_mailings e', 'e.subject',
            description: "DATE_FORMAT(e.datum, '%Y-%m-%d')",
            search: ['e.subject'],
        );
        yield $this->type('product-export', 'ProductFeed\\ProductFeed', 's_export e', 'e.name',
            description: 'e.filename',
            active: 'e.active',
            search: ['e.name'],
            filters: $active,
        );
    }

    /**
     * @param list<string>                                                           $search
     * @param array<string, EntityFilter>                                            $filters
     * @param array{from: string, number: string}|null                               $numberSource
     * @param (Closure(list<array<string, mixed>>): list<array<string, mixed>>)|null $finish
     * @param Rights|null                                                            $rights       instead of the rights of the model
     */
    private function type(
        string $name,
        string $model,
        string $from,
        string $label,
        ?string $description = null,
        ?string $active = null,
        ?string $number = null,
        array $search = [],
        array $filters = [],
        ?string $searchOnly = null,
        ?string $searchOnlyWithoutFilter = null,
        bool $searchId = false,
        ?array $numberSource = null,
        ?Closure $finish = null,
        ?array $rights = null,
    ): TableEntityType {
        return new TableEntityType(
            $this->connection,
            $name,
            $rights ?? EntityAccess::entityRights(self::MODELS . $model),
            $from,
            'e.id',
            $label,
            $description,
            $active,
            $number,
            $search,
            $filters,
            self::MODELS . $model,
            null,
            $searchOnly,
            $searchOnlyWithoutFilter,
            $searchId,
            $numberSource,
            $finish
        );
    }

    /**
     * Name of the article with the text of the variant, and the preview of the article.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function finishVariants(array $rows): array
    {
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        if ($ids === []) {
            return $rows;
        }
        $variants = $this->connection->fetchAllAssociativeIndexed(
            "SELECT d.id, d.articleID, d.additionaltext,
                    (SELECT GROUP_CONCAT(o.name ORDER BY g.position, g.id SEPARATOR ' / ')
                     FROM s_article_configurator_option_relations r
                     INNER JOIN s_article_configurator_options o ON o.id = r.option_id
                     INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
                     WHERE r.article_id = d.id) AS options
             FROM s_articles_details d
             WHERE d.id IN (?)",
            [$ids],
            [ArrayParameterType::INTEGER]
        );
        $images = $this->articleImages(array_values(array_unique(array_map(static fn (array $variant): int => (int) $variant['articleID'], $variants))));
        foreach ($rows as $index => $row) {
            $variant = $variants[(int) $row['id']] ?? [];
            $text = trim((string) ($variant['additionaltext'] ?? ''));
            $text = $text !== '' ? $text : (string) ($variant['options'] ?? '');
            $rows[$index]['label'] = $row['label'] . ($text !== '' ? ', ' . $text : '');
            $rows[$index]['image'] = $images[(int) ($variant['articleID'] ?? 0)] ?? null;
        }

        return $rows;
    }

    /**
     * Names of the parents as description.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function finishCategories(array $rows): array
    {
        $paths = [];
        foreach ($this->categories->byIds(array_map(static fn (array $row): int => (int) $row['id'], $rows)) as $category) {
            $paths[$category['id']] = implode(' > ', $category['path']);
        }
        foreach ($rows as $index => $row) {
            $rows[$index]['description'] = $paths[(int) $row['id']] ?? null;
        }

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function finishMedia(array $rows): array
    {
        $media = $this->media->byIds(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        foreach ($rows as $index => $row) {
            $rows[$index]['image'] = $media[(int) $row['id']]['previewPath'] ?? null;
        }

        return $rows;
    }

    /**
     * Preview of the main image by article id.
     *
     * @param list<int> $articleIds
     *
     * @return array<int, string|null>
     */
    private function articleImages(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $images = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT i.articleID, m.type, m.name, m.extension
             FROM s_articles_img i
             INNER JOIN s_media m ON m.id = i.media_id
             WHERE i.articleID IN (?) AND i.main = 1 AND i.parent_id IS NULL
             ORDER BY i.position DESC, i.id DESC',
            [$articleIds],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $images[(int) $row['articleID']] = $this->media->previewPath((string) $row['type'], (string) $row['name'], (string) $row['extension']);
        }

        return $images;
    }

    private function text(string $name, string $default): string
    {
        $text = $this->snippets->getNamespace(self::SNIPPETS)->get($name);

        return \is_string($text) && $text !== '' ? $text : $default;
    }
}
