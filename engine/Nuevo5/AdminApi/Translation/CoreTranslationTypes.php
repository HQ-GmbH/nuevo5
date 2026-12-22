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

namespace Nuevo5\AdminApi\Translation;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;

/**
 * Translation types of the core, with the object types and keys the Ext JS modules and the shop use. The right to
 * translate is the right to change the record. Articles keep their own routes (ArticleTranslationController).
 */
final class CoreTranslationTypes implements TranslationTypeProvider
{
    private const HTML = ConfigFieldMapper::TYPE_HTML;

    private const TEXTAREA = ConfigFieldMapper::TYPE_TEXTAREA;

    private const BOOLEAN = ConfigFieldMapper::TYPE_BOOLEAN;

    private const SELECT = ConfigFieldMapper::TYPE_SELECT;

    /**
     * Types of a form field, as the forms module offers them
     */
    private const FORM_FIELD_TYPES = ['text', 'text2', 'checkbox', 'email', 'select', 'radio', 'date', 'textarea', 'hidden', 'nourl'];

    private const FACETS_WITH_UNIT = ['WeightFacet', 'WidthFacet', 'HeightFacet', 'LengthFacet', 'ProductAttributeFacet'];

    public function __construct(private readonly Connection $connection, private readonly ContentRefresh $refresh)
    {
    }

    public function types(): iterable
    {
        $refresh = $this->refresh;
        $everything = static function () use ($refresh): void {
            $refresh->everything();
        };

        yield $this->type('manufacturer', 'supplier', false, ['supplier', 'read', 'update'], 's_articles_supplier', 'name', [
            [new TranslationField('description', type: self::HTML), 'description'],
            [new TranslationField('metaTitle', maxLength: 255), 'meta_title'],
            [new TranslationField('metaDescription', type: self::TEXTAREA), 'meta_description'],
            [new TranslationField('metaKeywords', type: self::TEXTAREA), 'meta_keywords'],
        ], 's_articles_supplier_attributes', saved: function (int $id, int $shopId): void {
            $this->refresh->articles($this->ids('SELECT id FROM s_articles WHERE supplierID = ? LIMIT ' . (ContentRefresh::MAX_SINGLE + 1), $id));
            // The page of the manufacturer belongs to the main category of the shop and may have no articles
            foreach ($this->ids('SELECT category_id FROM s_core_shops WHERE active = 1 AND category_id IS NOT NULL AND ? IN (id, fallback_id)', $shopId) as $categoryId) {
                $this->refresh->category($categoryId);
            }
            $this->refresh->seo('manufacturer', $id, $shopId);
        });

        yield $this->type('category', 'category', false, ['category', 'read', 'update'], 's_categories', 'description', [
            [new TranslationField('name', 'description', maxLength: 255), 'description'],
            [new TranslationField('streamId', type: ConfigFieldMapper::TYPE_ENTITY, options: ConfigFieldMapper::entity('product-stream', 'id', false)), 'stream_id'],
            [new TranslationField('external', maxLength: 255), 'external'],
            [new TranslationField('externalTarget', type: self::SELECT, options: self::options(['_parent', '_blank'])), 'external_target'],
            [new TranslationField('imagePath', type: ConfigFieldMapper::TYPE_MEDIA, options: ConfigFieldMapper::media('image', 'id', false)), 'mediaID'],
            [new TranslationField('cmsHeadline', 'cmsheadline', maxLength: 255), 'cmsheadline'],
            [new TranslationField('cmsText', 'cmstext', self::HTML), 'cmstext'],
            [new TranslationField('metaTitle', 'metatitle', maxLength: 255), 'meta_title'],
            [new TranslationField('metaDescription', 'metadescription', self::TEXTAREA), 'metadescription'],
            [new TranslationField('metaKeywords', 'metakeywords', self::TEXTAREA), 'metakeywords'],
        ], 's_categories_attributes', saved: static function (int $id) use ($refresh): void {
            $refresh->category($id);
        });

        yield $this->type('property-set', 'propertygroup', false, ['property', 'read', 'update'], 's_filter', 'name', [
            [new TranslationField('name', 'groupName', maxLength: 255), 'name'],
        ], 's_filter_attributes', saved: $everything);
        yield $this->type('property-group', 'propertyoption', false, ['property', 'read', 'update'], 's_filter_options', 'name', [
            [new TranslationField('name', 'optionName', maxLength: 255), 'name'],
            [new TranslationField('sliderUnit', maxLength: 30), 'slider_unit'],
        ], 's_filter_options_attributes', saved: $everything);
        yield $this->type('property-value', 'propertyvalue', false, ['property', 'read', 'update'], 's_filter_values', 'value', [
            [new TranslationField('value', 'optionValue', maxLength: 255), 'value'],
        ], 's_filter_values_attributes', saved: function (int $id): void {
            // The filters of a listing also name the values of articles on its other pages
            if ($this->ids('SELECT articleID FROM s_filter_articles WHERE valueID = ? LIMIT 1', $id) !== []) {
                $this->refresh->everything();
            }
        });

        yield $this->type('blog-article', 'blog', false, ['blog', 'read', 'update'], 's_blog', 'title', [
            [new TranslationField('title', maxLength: 255), 'title'],
            [new TranslationField('shortDescription', type: self::TEXTAREA), 'short_description'],
            [new TranslationField('description', type: self::HTML), 'description'],
            [new TranslationField('metaTitle', maxLength: 255), 'meta_title'],
            [new TranslationField('metaKeywords', 'metaKeyWords', self::TEXTAREA), 'meta_keywords'],
            [new TranslationField('metaDescription', type: self::TEXTAREA), 'meta_description'],
        ], 's_blog_attributes', saved: function (int $id, int $shopId): void {
            // Blog pages carry the cache id of their category
            foreach ($this->ids('SELECT category_id FROM s_blog WHERE id = ? AND category_id > 0', $id) as $categoryId) {
                $this->refresh->category($categoryId);
            }
            $this->refresh->seo('blog-article', $id, $shopId);
        });

        yield $this->type('shop-page', 'page', false, [['site', 'read'], ['site', 'updateSite']], 's_cms_static', 'description', [
            [new TranslationField('description', maxLength: 255), 'description'],
            [new TranslationField('html', type: self::HTML), 'html'],
            [new TranslationField('link', maxLength: 255), 'link'],
            [new TranslationField('pageTitle', 'page_title', maxLength: 255), 'page_title'],
            [new TranslationField('metaKeywords', 'meta_keywords', self::TEXTAREA), 'meta_keywords'],
            [new TranslationField('metaDescription', 'meta_description', self::TEXTAREA), 'meta_description'],
        ], 's_cms_static_attributes', saved: static function (int $id, int $shopId) use ($refresh): void {
            $refresh->shopPage($id);
            // The menus on every page show the name
            $refresh->everything();
            $refresh->seo('shop-page', $id, $shopId);
        });

        yield $this->type('form', 'forms', false, ['form', 'read', 'createupdate'], 's_cms_support', 'name', [
            [new TranslationField('name', maxLength: 255), 'name'],
            [new TranslationField('email', maxLength: 255), 'email'],
            [new TranslationField('emailSubject', maxLength: 255), 'email_subject'],
            [new TranslationField('emailTemplate', type: self::TEXTAREA), 'email_template'],
            [new TranslationField('text', type: self::HTML), 'text'],
            [new TranslationField('text2', type: self::HTML), 'text2'],
            [new TranslationField('metaTitle', maxLength: 255), 'meta_title'],
            [new TranslationField('metaKeywords', type: self::TEXTAREA), 'meta_keywords'],
            [new TranslationField('metaDescription', type: self::TEXTAREA), 'meta_description'],
        ], 's_cms_support_attributes', saved: static function (int $id, int $shopId) use ($refresh): void {
            $refresh->form($id);
            $refresh->seo('form', $id, $shopId);
        });
        yield $this->type('form-field', 'forms_elements', false, ['form', 'read', 'createupdate'], 's_cms_support_fields', 'label', [
            [new TranslationField('name', maxLength: 255), 'name'],
            [new TranslationField('label', maxLength: 255), 'label'],
            [new TranslationField('type', 'typ', self::SELECT, options: self::options(self::FORM_FIELD_TYPES)), 'typ'],
            [new TranslationField('class', maxLength: 255), 'class'],
            [new TranslationField('value', maxLength: 255), 'value'],
            [new TranslationField('note', maxLength: 255), 'note'],
            [new TranslationField('errorMessage', 'error_msg', maxLength: 255), 'error_msg'],
            [new TranslationField('required', type: self::BOOLEAN), 'required'],
        ], saved: function (int $id): void {
            foreach ($this->ids('SELECT supportID FROM s_cms_support_fields WHERE id = ?', $id) as $formId) {
                $this->refresh->form($formId);
            }
        });

        yield $this->type('product-stream', 'productStream', false, ['productstream', 'read', 'update'], 's_product_streams', 'name', [
            [new TranslationField('name', maxLength: 255), 'name'],
            [new TranslationField('description', type: self::HTML), 'description'],
        ], 's_product_streams_attributes', saved: function (int $id): void {
            foreach ($this->ids('SELECT id FROM s_categories WHERE stream_id = ?', $id) as $categoryId) {
                $this->refresh->category($categoryId);
            }
        });

        yield $this->type('emotion', 'emotion', false, ['emotion', 'read', 'update'], 's_emotion', 'name', [
            [new TranslationField('name', maxLength: 255), 'name'],
            [new TranslationField('seoTitle', maxLength: 255), 'seo_title'],
            [new TranslationField('seoKeywords', type: self::TEXTAREA), 'seo_keywords'],
            [new TranslationField('seoDescription', type: self::TEXTAREA), 'seo_description'],
        ], 's_emotion_attributes', saved: static function (int $id, int $shopId) use ($refresh): void {
            $refresh->emotion($id);
            $refresh->seo('emotion', $id, $shopId);
        });

        // The HTML part is a template, so it is edited as source text
        yield $this->type('mail-template', 'config_mails', false, ['mail', 'read', 'update'], 's_core_config_mails', 'name', [
            [new TranslationField('fromMail', maxLength: 255), 'frommail'],
            [new TranslationField('fromName', maxLength: 255), 'fromname'],
            [new TranslationField('subject', maxLength: 255), 'subject'],
            [new TranslationField('content', type: self::TEXTAREA), 'content'],
            [new TranslationField('contentHtml', type: self::TEXTAREA), 'contentHTML'],
        ], 's_core_config_mails_attributes');

        yield $this->type('payment-method', 'config_payment', true, ['payment', 'read', 'update'], 's_core_paymentmeans', 'description', [
            [new TranslationField('description', maxLength: 255), 'description'],
            [new TranslationField('additionalDescription', type: self::HTML), 'additionaldescription'],
        ], 's_core_paymentmeans_attributes');
        yield $this->type('shipping-method', 'config_dispatch', true, ['shipping', 'read', 'update'], 's_premium_dispatch', 'name', [
            [new TranslationField('name', 'dispatch_name', maxLength: 255), 'name'],
            [new TranslationField('description', 'dispatch_description', self::HTML), 'description'],
            [new TranslationField('statusLink', 'dispatch_status_link', self::TEXTAREA), 'status_link'],
        ], 's_premium_dispatch_attributes');

        $config = ['config', 'read', 'update'];
        yield $this->type('country', 'config_countries', true, $config, 's_core_countries', 'countryname', [
            [new TranslationField('name', 'countryname', maxLength: 255), 'countryname'],
            [new TranslationField('description', 'notice', self::TEXTAREA), 'notice'],
            [new TranslationField('active', type: self::BOOLEAN), 'active'],
            [new TranslationField('allowShipping', 'allow_shipping', self::BOOLEAN), 'allow_shipping'],
        ], 's_core_countries_attributes', saved: $everything);
        yield $this->type('country-state', 'config_country_states', true, $config, 's_core_countries_states', 'name', [
            [new TranslationField('name', maxLength: 255), 'name'],
        ], 's_core_countries_states_attributes', saved: $everything);
        yield $this->type('unit', 'config_units', true, $config, 's_core_units', 'description', [
            [new TranslationField('name', 'description', maxLength: 255), 'description'],
            [new TranslationField('unit', maxLength: 255), 'unit'],
        ], saved: $everything);
        yield $this->type('document-type', 'documents', true, $config, 's_core_documents', 'name', [
            [new TranslationField('name', maxLength: 255), 'name'],
        ], extra: $this->documentElements(...));
        yield $this->type('facet', 'custom_facet', true, $config, 's_search_custom_facet', 'name', [], extra: static fn (int $id, array $row): array => self::facetFields($row), saved: $everything);
        yield $this->type('sorting', 'custom_sorting', true, $config, 's_search_custom_sorting', 'label', [
            [new TranslationField('label', maxLength: 255), 'label'],
        ], saved: $everything);
    }

    /**
     * @param array{0: string, 1: string, 2: string}|array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}} $rights  resource, privilege to read and to save
     * @param list<array{0: TranslationField, 1: string}>                                                                  $columns
     * @param (Closure(int, array<string, mixed>): list<array{0: TranslationField, 1: mixed}>)|null                        $extra
     * @param (Closure(int, int): void)|null                                                                               $saved
     */
    private function type(string $name, string $objectType, bool $collective, array $rights, string $table, string $labelColumn, array $columns, ?string $attributeTable = null, ?Closure $extra = null, ?Closure $saved = null): TableTranslationType
    {
        [$read, $save] = \is_array($rights[0]) ? [$rights[0], $rights[1]] : [[$rights[0], $rights[1]], [$rights[0], $rights[2] ?? '']];

        return new TableTranslationType($this->connection, $name, [$read], [$save], new TranslationStorage($objectType, $collective), $table, $labelColumn, $columns, $attributeTable, $extra, $saved);
    }

    /**
     * Content and style of each element of a document.
     *
     * @return list<array{0: TranslationField, 1: mixed}>
     */
    private function documentElements(int $id): array
    {
        $fields = [];
        $rows = $this->connection->fetchAllAssociative("SELECT name, value, style FROM s_core_documents_box WHERE documentID = ? AND name <> '' ORDER BY id", [$id]);
        foreach ($rows as $row) {
            $name = (string) $row['name'];
            $fields[$name . '_Value'] = [new TranslationField($name . '_Value', type: self::HTML, label: $name), $row['value']];
            $fields[$name . '_Style'] = [new TranslationField($name . '_Style', type: self::TEXTAREA, label: $name . ' (CSS)'), $row['style']];
        }

        return array_values($fields);
    }

    /**
     * Texts of a filter of the listing; the originals are in the serialized definition of the filter.
     *
     * @param array<string, mixed> $row
     *
     * @return list<array{0: TranslationField, 1: mixed}>
     */
    private static function facetFields(array $row): array
    {
        $definition = json_decode((string) ($row['facet'] ?? ''), true);
        $class = \is_array($definition) ? (string) array_key_first($definition) : '';
        $facet = \is_array($definition) && \is_array($definition[$class] ?? null) ? $definition[$class] : [];
        $kind = substr((string) strrchr('\\' . $class, '\\'), 1);

        $fields = [[new TranslationField('label', maxLength: 255), $facet['label'] ?? $row['name'] ?? null]];
        if ($kind === 'CategoryFacet') {
            $fields[] = [new TranslationField('depth', type: ConfigFieldMapper::TYPE_INTEGER, options: ['min' => 0.0]), $facet['depth'] ?? null];
        }
        if (\in_array($kind, self::FACETS_WITH_UNIT, true)) {
            $fields[] = [new TranslationField('suffix', maxLength: 255), $facet['suffix'] ?? null];
            $fields[] = [new TranslationField('digits', type: ConfigFieldMapper::TYPE_INTEGER, options: ['min' => 0.0]), $facet['digits'] ?? null];
        }

        return $fields;
    }

    /**
     * @param list<string> $values
     *
     * @return array{multiple: false, options: list<array{value: string, label: string}>}
     */
    private static function options(array $values): array
    {
        return ['multiple' => false, 'options' => array_map(static fn (string $value): array => ['value' => $value, 'label' => $value], $values)];
    }

    /**
     * @return list<int>
     */
    private function ids(string $sql, int $id): array
    {
        return array_values(array_unique(array_map(intval(...), $this->connection->fetchFirstColumn($sql, [$id]))));
    }
}
