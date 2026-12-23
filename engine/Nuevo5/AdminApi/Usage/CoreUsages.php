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

namespace Nuevo5\AdminApi\Usage;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/**
 * Where the records of the core are used. Orders keep a reference to the payment method, the shipping method, the
 * country, the currency, the tax rate and the shop, so those cannot be deleted once an order uses them (status -1:
 * abandoned baskets, no orders).
 */
final class CoreUsages
{
    /**
     * Categories (id) with their product streams (stream_id). The translation of a category can name another stream
     * for a language ("streamId" in the serialized data, as a number or as text).
     */
    public const STREAM_CATEGORIES = 'SELECT id, stream_id FROM s_categories WHERE stream_id IS NOT NULL'
        . ' UNION SELECT c.id, s.id FROM s_core_translations t JOIN s_categories c ON c.id = CAST(t.objectkey AS UNSIGNED)'
        . " JOIN s_product_streams s ON t.objectdata LIKE CONCAT('%s:8:\"streamId\";i:', s.id, ';%')"
        . " OR t.objectdata LIKE CONCAT('%s:8:\"streamId\";s:', CHAR_LENGTH(s.id), ':\"', s.id, '\";%') WHERE t.objecttype = 'category'";

    /**
     * Joins from a product stream "r" to the shopping worlds "e" that show it: in a slider or a side view, or as a source
     * of the articles in free areas. In one condition, so that a shopping world counts once.
     */
    public const STREAM_EMOTIONS = "JOIN s_emotion e ON e.preview_id IS NULL AND (e.autofill REGEXP CONCAT('\"streamId\":', r.id, '[^0-9]')"
        . ' OR EXISTS (SELECT 1 FROM s_library_component_field f JOIN s_emotion_element_value v ON v.fieldID = f.id JOIN s_emotion_element l ON l.id = v.elementID'
        . " WHERE f.name IN ('article_slider_stream', 'sideview_stream_selection') AND l.emotionID = e.id AND v.value = CAST(r.id AS CHAR)))";

    /**
     * A category with all categories below it, because deleting a category deletes its subtree
     */
    private const SUBTREE = "JOIN s_categories c ON c.id = r.id OR c.path LIKE CONCAT('%|', r.id, '|%') ";

    /**
     * Payment methods for which only one country is chosen
     */
    private const ONLY_COUNTRY = 'SELECT paymentID, MIN(countryID) AS countryID FROM s_core_paymentmeans_countries GROUP BY paymentID HAVING COUNT(DISTINCT countryID) = 1';

    /**
     * Payment methods for which only one shop is chosen
     */
    private const ONLY_SHOP = 'SELECT paymentID, MIN(subshopID) AS subshopID FROM s_core_paymentmeans_subshops GROUP BY paymentID HAVING COUNT(DISTINCT subshopID) = 1';

    /**
     * Emotions of a category for which only one shop is chosen
     */
    private const ONLY_SHOP_EMOTION = 'SELECT s.emotion_id, MIN(s.shop_id) AS shop_id FROM s_emotion_shops s JOIN s_emotion e ON e.id = s.emotion_id AND e.is_landingpage = 0 AND e.preview_id IS NULL GROUP BY s.emotion_id HAVING COUNT(DISTINCT s.shop_id) = 1';

    /**
     * Copies of emotions made for the preview do not count
     */
    private const NO_PREVIEW = 'AND e.preview_id IS NULL';

    /**
     * Emotion of a stored value, as in the shop by its element: the number at the value itself can be outdated
     */
    private const EMOTION_OF_VALUE = ' JOIN s_emotion_element l ON l.id = u.elementID JOIN s_emotion e ON e.id = l.emotionID ' . self::NO_PREVIEW;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function provider(string $recordType): UsageProvider
    {
        [$table, $rules] = match ($recordType) {
            'manufacturer' => ['s_articles_supplier', [
                self::inUse('article', 'JOIN s_articles u ON u.supplierID = r.id', reassign: true),
                self::inUse('voucher', 'JOIN s_emarketing_vouchers u ON u.bindtosupplier = r.id', reassign: true),
                self::removed('product-export', 'JOIN s_export_suppliers u ON u.supplierID = r.id', 'u.feedID'),
                // Selection of a manufacturer slider as JSON; the shop leaves out deleted ones
                self::removed('emotion', "JOIN s_library_component_field f ON f.name = 'selected_manufacturers' JOIN s_emotion_element_value u ON u.fieldID = f.id AND u.value REGEXP CONCAT('supplierId[\": ]+', r.id, '[^0-9]')" . self::EMOTION_OF_VALUE, 'e.id'),
            ]],
            'category' => ['s_categories', [
                self::inUse('shop', self::SUBTREE . 'JOIN s_core_shops u ON u.category_id = c.id', reassign: true),
                self::inUse('blog-article', self::SUBTREE . 'JOIN s_blog u ON u.category_id = c.id', reassign: true),
                self::inUse('product-export', self::SUBTREE . 'JOIN s_export u ON u.categoryID = c.id', reassign: true),
                self::inUse('risk-rule', self::SUBTREE . "JOIN s_core_rulesets u ON (u.rule1 = 'ARTICLESFROM' AND u.value1 = CAST(c.id AS CHAR)) OR (u.rule2 = 'ARTICLESFROM' AND u.value2 = CAST(c.id AS CHAR))", reassign: true),
                // Source of the articles in free areas; the plain condition first, because a subtree can be large
                self::inUse('emotion', self::SUBTREE . "JOIN s_emotion e ON e.autofill LIKE '%\"categoryId\":%' AND e.autofill REGEXP CONCAT('\"categoryId\":', c.id, '[^0-9]') " . self::NO_PREVIEW, 'e.id', reassign: true),
                self::removed('category', "JOIN s_categories u ON u.path LIKE CONCAT('%|', r.id, '|%')"),
                self::removed('article', self::SUBTREE . 'JOIN s_articles_categories u ON u.categoryID = c.id', 'u.articleID'),
                self::removed('banner', self::SUBTREE . 'JOIN s_emarketing_banners u ON u.categoryID = c.id'),
                self::removed('emotion', self::SUBTREE . 'JOIN s_emotion_categories u ON u.category_id = c.id JOIN s_emotion e ON e.id = u.emotion_id ' . self::NO_PREVIEW, 'u.emotion_id'),
                self::removed('shipping-method', self::SUBTREE . 'JOIN s_premium_dispatch_categories u ON u.categoryID = c.id', 'u.dispatchID'),
            ]],
            'customer-group' => ['s_core_customergroups', [
                // "validation": customers waiting for their approval in this group
                self::inUse('customer', 'JOIN s_user u ON u.customergroup = r.groupkey OR u.validation = r.groupkey', reassign: true),
                self::inUse('shop', 'JOIN s_core_shops u ON u.customer_group_id = r.id', reassign: true),
                self::inUse('shipping-method', 'JOIN s_premium_dispatch u ON u.customergroupID = r.id', reassign: true),
                self::inUse('voucher', 'JOIN s_emarketing_vouchers u ON u.customergroup = r.id', reassign: true),
                self::inUse('product-export', 'JOIN s_export u ON u.customergroupID = r.id', reassign: true),
                self::inUse('risk-rule', "JOIN s_core_rulesets u ON (u.rule1 IN ('CUSTOMERGROUPIS', 'CUSTOMERGROUPISNOT') AND u.value1 = r.groupkey) OR (u.rule2 IN ('CUSTOMERGROUPIS', 'CUSTOMERGROUPISNOT') AND u.value2 = r.groupkey)", reassign: true),
                // Newsletters not sent completely; recipients are serialized with the key of the group
                self::inUse('newsletter', "JOIN s_campaigns_mailings u ON u.status < 2 AND (u.customergroup = r.groupkey OR u.`groups` LIKE CONCAT('%s:', LENGTH(r.groupkey), ':\"', r.groupkey, '\";a:%'))", reassign: true),
                self::removed('article-price', 'JOIN s_articles_prices u ON u.pricegroup = r.groupkey'),
                self::removed('configurator-price', 'JOIN s_article_configurator_template_prices u ON u.customer_group_key = r.groupkey'),
                self::removed('article', 'JOIN s_articles_avoid_customergroups u ON u.customergroupID = r.id', 'u.articleID'),
                self::removed('category', 'JOIN s_categories_avoid_customergroups u ON u.customergroupID = r.id', 'u.categoryID'),
                self::removed('tax-rule', 'JOIN s_core_tax_rules u ON u.customer_groupID = r.id'),
                self::removed('price-group', 'JOIN s_core_pricegroups_discounts u ON u.customergroupID = r.id', 'u.groupID'),
            ]],
            // Articles that have the price group switched off do not count, deleting it clears their field
            'price-group' => ['s_core_pricegroups', [
                self::inUse('article', 'JOIN s_articles u ON u.pricegroupID = r.id AND u.pricegroupActive = 1', reassign: true),
            ]],
            'tax' => ['s_core_tax', [
                self::inUse('article', 'JOIN s_articles u ON u.taxID = r.id', reassign: true),
                self::inUse('shipping-method', 'JOIN s_premium_dispatch u ON u.tax_calculation = r.id', reassign: true),
                self::inUse('voucher', 'JOIN s_emarketing_vouchers u ON u.taxconfig = CAST(r.id AS CHAR)', reassign: true),
                self::inUse('order', 'JOIN s_order_details d ON d.taxID = r.id JOIN s_order u ON u.id = d.orderID AND u.status <> -1'),
                self::removed('tax-rule', 'JOIN s_core_tax_rules u ON u.groupID = r.id'),
            ]],
            'country' => ['s_core_countries', [
                self::inUse('order', 'JOIN (SELECT orderID, countryID FROM s_order_billingaddress UNION SELECT orderID, countryID FROM s_order_shippingaddress) u ON u.countryID = r.id', 'u.orderID', deactivate: true),
                self::inUse('customer', 'JOIN s_user_addresses u ON u.country_id = r.id', 'u.user_id', deactivate: true),
                self::removed('country-state', 'JOIN s_core_countries_states u ON u.countryID = r.id'),
                self::removed('shipping-method', 'JOIN s_premium_dispatch_countries u ON u.countryID = r.id', 'u.dispatchID'),
                // A payment method without any country is offered in all of them, so the last one must not be taken away
                self::inUse('payment-method', 'JOIN (' . self::ONLY_COUNTRY . ') u ON u.countryID = r.id', 'u.paymentID', reassign: true),
                // Assigned to the country or with a surcharge for its code
                self::removed('payment-method', "JOIN (SELECT paymentID, countryID FROM s_core_paymentmeans_countries UNION SELECT p.id, c.id FROM s_core_paymentmeans p JOIN s_core_countries c ON c.countryiso <> '' AND CONCAT(';', p.surchargestring) LIKE BINARY CONCAT('%;', c.countryiso, ':%')) u ON u.countryID = r.id AND NOT EXISTS (SELECT 1 FROM (" . self::ONLY_COUNTRY . ') o WHERE o.paymentID = u.paymentID AND o.countryID = r.id)', 'u.paymentID'),
                self::removed('tax-rule', 'JOIN s_core_tax_rules u ON u.countryID = r.id'),
            ]],
            'country-state' => ['s_core_countries_states', [
                self::inUse('order', 'JOIN (SELECT orderID, stateID FROM s_order_billingaddress UNION SELECT orderID, stateID FROM s_order_shippingaddress) u ON u.stateID = r.id', 'u.orderID', deactivate: true),
                self::inUse('customer', 'JOIN s_user_addresses u ON u.state_id = r.id', 'u.user_id', deactivate: true),
                self::removed('tax-rule', 'JOIN s_core_tax_rules u ON u.stateID = r.id'),
            ]],
            'country-area' => ['s_core_countries_areas', [
                self::inUse('country', 'JOIN s_core_countries u ON u.areaID = r.id', reassign: true),
                self::removed('tax-rule', 'JOIN s_core_tax_rules u ON u.areaID = r.id AND u.countryID IS NULL'),
            ]],
            'currency' => ['s_core_currencies', [
                self::inUse('order', 'JOIN s_order u ON u.currency = r.currency AND u.status <> -1'),
                self::inUse('shop', 'JOIN (SELECT id AS shop, currency_id FROM s_core_shops UNION SELECT shop_id, currency_id FROM s_core_shop_currencies) u ON u.currency_id = r.id', 'u.shop', reassign: true),
                self::inUse('product-export', 'JOIN s_export u ON u.currencyID = r.id', reassign: true),
            ]],
            'locale' => ['s_core_locales', [
                self::inUse('shop', 'JOIN s_core_shops u ON u.locale_id = r.id', reassign: true),
                self::inUse('user', 'JOIN s_core_auth u ON u.localeID = r.id', reassign: true),
                self::removed('snippet', 'JOIN s_core_snippets u ON u.localeID = r.id'),
            ]],
            'unit' => ['s_core_units', [
                self::inUse('article', 'JOIN s_articles_details u ON u.unitID = r.id', 'u.articleID', reassign: true),
            ]],
            'payment-method' => ['s_core_paymentmeans', [
                self::inUse('order', 'JOIN s_order u ON u.paymentID = r.id AND u.status <> -1', deactivate: true),
                self::inUse('customer', 'JOIN s_user u ON u.paymentID = r.id OR u.paymentpreset = r.id', deactivate: true),
                self::removed('shipping-method', 'JOIN s_premium_dispatch_paymentmeans u ON u.paymentID = r.id', 'u.dispatchID'),
                self::removed('risk-rule', 'JOIN s_core_rulesets u ON u.paymentID = r.id'),
            ]],
            'shipping-method' => ['s_premium_dispatch', [
                self::inUse('order', 'JOIN s_order u ON u.dispatchID = r.id AND u.status <> -1', deactivate: true),
            ]],
            'holiday' => ['s_premium_holidays', [
                self::removed('shipping-method', 'JOIN s_premium_dispatch_holidays u ON u.holidayID = r.id', 'u.dispatchID'),
            ]],
            'product-stream' => ['s_product_streams', [
                self::inUse('category', 'JOIN (' . self::STREAM_CATEGORIES . ') u ON u.stream_id = r.id', reassign: true),
                self::inUse('emotion', self::STREAM_EMOTIONS, 'e.id', reassign: true),
                self::removed('article', 'JOIN s_product_streams_articles u ON u.stream_id = r.id', 'u.article_id'),
            ]],
            'property-set' => ['s_filter', [
                self::reset('article', 'JOIN s_articles u ON u.filtergroupID = r.id'),
            ]],
            'property-group' => ['s_filter_options', [
                self::removed('article', 'JOIN s_filter_values v ON v.optionID = r.id JOIN s_filter_articles u ON u.valueID = v.id', 'u.articleID'),
                self::removed('property-set', 'JOIN s_filter_relations u ON u.optionID = r.id', 'u.groupID'),
                self::removed('property-value', 'JOIN s_filter_values u ON u.optionID = r.id'),
            ]],
            'property-value' => ['s_filter_values', [
                self::removed('article', 'JOIN s_filter_articles u ON u.valueID = r.id', 'u.articleID'),
            ]],
            'shop' => ['s_core_shops', [
                self::inUse('order', 'JOIN s_order u ON (u.subshopID = r.id OR u.language = CAST(r.id AS CHAR)) AND u.status <> -1', deactivate: true),
                self::inUse('customer', 'JOIN s_user u ON u.subshopID = r.id OR u.language = CAST(r.id AS CHAR)', deactivate: true),
                self::inUse('shop', 'JOIN s_core_shops u ON (u.main_id = r.id OR u.fallback_id = r.id) AND u.id <> r.id', reassign: true),
                self::inUse('voucher', 'JOIN s_emarketing_vouchers u ON u.subshopID = r.id', reassign: true),
                self::inUse('shipping-method', 'JOIN s_premium_dispatch u ON u.multishopID = r.id', reassign: true),
                self::inUse('product-export', 'JOIN s_export u ON u.languageID = r.id OR u.multishopID = r.id', reassign: true),
                // The same goes for emotions of a category; a landing page without a shop is in none
                self::inUse('emotion', 'JOIN (' . self::ONLY_SHOP_EMOTION . ') u ON u.shop_id = r.id', 'u.emotion_id', reassign: true),
                self::removed('emotion', 'JOIN s_emotion_shops u ON u.shop_id = r.id AND NOT EXISTS (SELECT 1 FROM (' . self::ONLY_SHOP_EMOTION . ') o WHERE o.emotion_id = u.emotion_id AND o.shop_id = r.id) JOIN s_emotion e ON e.id = u.emotion_id ' . self::NO_PREVIEW, 'u.emotion_id'),
                self::inUse('risk-rule', "JOIN s_core_rulesets u ON (u.rule1 IN ('SUBSHOP', 'SUBSHOPNOT') AND u.value1 = CAST(r.id AS CHAR)) OR (u.rule2 IN ('SUBSHOP', 'SUBSHOPNOT') AND u.value2 = CAST(r.id AS CHAR))", reassign: true),
                // A payment method without any shop is offered in all of them, so the last one must not be taken away
                self::inUse('payment-method', 'JOIN (' . self::ONLY_SHOP . ') u ON u.subshopID = r.id', 'u.paymentID', reassign: true),
                self::removed('payment-method', 'JOIN s_core_paymentmeans_subshops u ON u.subshopID = r.id AND NOT EXISTS (SELECT 1 FROM (' . self::ONLY_SHOP . ') o WHERE o.paymentID = u.paymentID AND o.subshopID = r.id)', 'u.paymentID'),
                self::removed('translation', 'JOIN s_core_translations u ON u.objectlanguage = CAST(r.id AS CHAR)'),
            ]],
            default => throw new InvalidArgumentException(sprintf('No usages are defined for "%s".', $recordType)),
        };

        return new TableUsageProvider($this->connection, $recordType, $table, $rules);
    }

    private static function inUse(string $type, string $join, string $id = 'u.id', bool $reassign = false, bool $deactivate = false): UsageRule
    {
        return new UsageRule($type, Usage::EFFECT_BLOCKS, $join, $id, $deactivate ? Usage::SUGGEST_DEACTIVATE : ($reassign ? Usage::SUGGEST_REASSIGN : null));
    }

    private static function removed(string $type, string $join, string $id = 'u.id'): UsageRule
    {
        return new UsageRule($type, Usage::EFFECT_REMOVES, $join, $id);
    }

    private static function reset(string $type, string $join, string $id = 'u.id'): UsageRule
    {
        return new UsageRule($type, Usage::EFFECT_RESETS, $join, $id);
    }
}
