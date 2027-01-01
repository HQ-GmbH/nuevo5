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

/*
 * Tables of the shop itself. Any other table belongs to a plugin or a content type; removing the demo data is more careful
 * with those, because nothing is known about their columns. DemoDataReferencesTest compares the list with the database.
 */
return [
    's_addon_premiums', 's_article_configurator_dependencies', 's_article_configurator_groups', 's_article_configurator_groups_attributes',
    's_article_configurator_option_relations', 's_article_configurator_options', 's_article_configurator_options_attributes', 's_article_configurator_price_variations',
    's_article_configurator_set_group_relations', 's_article_configurator_set_option_relations', 's_article_configurator_sets', 's_article_configurator_template_prices',
    's_article_configurator_template_prices_attributes', 's_article_configurator_templates', 's_article_configurator_templates_attributes', 's_article_img_mapping_rules',
    's_article_img_mappings', 's_articles', 's_articles_also_bought_ro', 's_articles_attributes', 's_articles_avoid_customergroups', 's_articles_categories',
    's_articles_categories_ro', 's_articles_categories_seo', 's_articles_details', 's_articles_downloads', 's_articles_downloads_attributes', 's_articles_esd',
    's_articles_esd_attributes', 's_articles_esd_serials', 's_articles_img', 's_articles_img_attributes', 's_articles_information', 's_articles_information_attributes',
    's_articles_notification', 's_articles_notification_attributes', 's_articles_prices', 's_articles_prices_attributes', 's_articles_relationships', 's_articles_similar',
    's_articles_similar_shown_ro', 's_articles_supplier', 's_articles_supplier_attributes', 's_articles_top_seller_ro', 's_articles_translations', 's_articles_vote',
    's_attribute_configuration', 's_benchmark_config', 's_billing_template', 's_blog', 's_blog_assigned_articles', 's_blog_attributes', 's_blog_comments', 's_blog_media',
    's_blog_tags', 's_campaigns_articles', 's_campaigns_banner', 's_campaigns_containers', 's_campaigns_groups', 's_campaigns_html', 's_campaigns_links', 's_campaigns_logs',
    's_campaigns_mailaddresses', 's_campaigns_maildata', 's_campaigns_mailings', 's_campaigns_positions', 's_campaigns_sender', 's_campaigns_templates', 's_categories',
    's_categories_attributes', 's_categories_avoid_customergroups', 's_categories_manual_sorting', 's_cms_static', 's_cms_static_attributes', 's_cms_static_groups',
    's_cms_support', 's_cms_support_attributes', 's_cms_support_fields', 's_content_types', 's_core_acl_privilege_requirements', 's_core_acl_privileges', 's_core_acl_resources',
    's_core_acl_roles', 's_core_auth', 's_core_auth_attributes', 's_core_auth_config', 's_core_auth_roles', 's_core_config_element_translations', 's_core_config_elements',
    's_core_config_form_translations', 's_core_config_forms', 's_core_config_mails', 's_core_config_mails_attachments', 's_core_config_mails_attributes', 's_core_config_values',
    's_core_countries', 's_core_countries_areas', 's_core_countries_attributes', 's_core_countries_states', 's_core_countries_states_attributes', 's_core_currencies',
    's_core_customergroups', 's_core_customergroups_attributes', 's_core_customergroups_discounts', 's_core_customerpricegroups', 's_core_detail_states', 's_core_documents',
    's_core_documents_box', 's_core_engine_elements', 's_core_engine_groups', 's_core_licenses', 's_core_locales', 's_core_log', 's_core_menu', 's_core_optin',
    's_core_payment_data', 's_core_payment_instance', 's_core_paymentmeans', 's_core_paymentmeans_attributes', 's_core_paymentmeans_countries', 's_core_paymentmeans_subshops',
    's_core_plugin_categories', 's_core_plugins', 's_core_pricegroups', 's_core_pricegroups_discounts', 's_core_rewrite_urls', 's_core_rulesets', 's_core_sessions',
    's_core_sessions_backend', 's_core_shop_currencies', 's_core_shop_pages', 's_core_shops', 's_core_shops_attributes', 's_core_snippets', 's_core_states', 's_core_subscribes',
    's_core_tax', 's_core_tax_rules', 's_core_templates', 's_core_templates_config_elements', 's_core_templates_config_layout', 's_core_templates_config_set',
    's_core_templates_config_values', 's_core_theme_settings', 's_core_translations', 's_core_units', 's_core_widget_views', 's_core_widgets', 's_crontab',
    's_customer_search_index', 's_customer_streams', 's_customer_streams_attributes', 's_customer_streams_mapping', 's_emarketing_banners', 's_emarketing_banners_attributes',
    's_emarketing_banners_statistics', 's_emarketing_lastarticles', 's_emarketing_partner', 's_emarketing_partner_attributes', 's_emarketing_referer', 's_emarketing_tellafriend',
    's_emarketing_voucher_codes', 's_emarketing_vouchers', 's_emarketing_vouchers_attributes', 's_emotion', 's_emotion_attributes', 's_emotion_categories', 's_emotion_element',
    's_emotion_element_value', 's_emotion_element_viewports', 's_emotion_preset_translations', 's_emotion_presets', 's_emotion_shops', 's_emotion_templates',
    's_es_backend_backlog', 's_es_backlog', 's_export', 's_export_articles', 's_export_attributes', 's_export_categories', 's_export_suppliers', 's_filter', 's_filter_articles',
    's_filter_attributes', 's_filter_options', 's_filter_options_attributes', 's_filter_relations', 's_filter_values', 's_filter_values_attributes', 's_library_component',
    's_library_component_field', 's_mail_log', 's_mail_log_contact', 's_mail_log_document', 's_mail_log_recipient', 's_media', 's_media_album', 's_media_album_settings',
    's_media_association', 's_media_attributes', 's_multi_edit_backup', 's_multi_edit_filter', 's_multi_edit_queue', 's_multi_edit_queue_articles', 's_nuevo5_admin_api_token',
    's_nuevo5_article_filter_templates', 's_nuevo5_article_import_templates', 's_nuevo5_article_mass_edit_items', 's_nuevo5_article_mass_edit_runs',
    's_nuevo5_background_run_starts', 's_nuevo5_background_worker', 's_nuevo5_category_copy_entries', 's_nuevo5_category_copy_runs', 's_nuevo5_category_runs',
    's_nuevo5_cron_alert', 's_nuevo5_cron_alert_problems', 's_nuevo5_cronjob_runs', 's_nuevo5_datev_debtors', 's_nuevo5_datev_document_guids', 's_nuevo5_datev_documents',
    's_nuevo5_datev_export_confirmations', 's_nuevo5_datev_exports', 's_nuevo5_datev_log', 's_nuevo5_datev_oss_rules', 's_nuevo5_datev_run_debtors', 's_nuevo5_datev_run_files', 's_nuevo5_datev_run_items',
    's_nuevo5_datev_runs', 's_nuevo5_datev_settings', 's_nuevo5_demo_records', 's_nuevo5_document_contents', 's_nuevo5_document_log', 's_nuevo5_document_positions', 's_nuevo5_documents', 's_nuevo5_e_invoice', 's_nuevo5_emotion_import_runs',
    's_nuevo5_list_exports', 's_nuevo5_maintenance_runs', 's_nuevo5_media_run_items', 's_nuevo5_media_runs', 's_nuevo5_missing_media', 's_nuevo5_newsletter_deliveries',
    's_nuevo5_newsletter_delivery_sums', 's_nuevo5_newsletter_runs', 's_nuevo5_not_found', 's_nuevo5_order_batch_items', 's_nuevo5_order_batch_runs', 's_nuevo5_order_shipping_taxes',
    's_nuevo5_plugin_migration_runs', 's_nuevo5_price_history', 's_nuevo5_product_export_runs', 's_nuevo5_review_token_used', 's_nuevo5_search_filler_words',
    's_nuevo5_search_index_changes', 's_nuevo5_search_index_runs', 's_nuevo5_secret', 's_nuevo5_stock_booking', 's_nuevo5_system_check_acknowledgements',
    's_nuevo5_system_check_results', 's_nuevo5_update_history', 's_nuevo5_update_settings', 's_nuevo5_voucher_code_runs', 's_nuevo5_webhook', 's_nuevo5_webhook_delivery',
    's_nuevo5_webhook_event', 's_nuevo5_webhook_received', 's_nuevo5_withdrawal', 's_order', 's_order_attributes', 's_order_basket', 's_order_basket_attributes',
    's_order_basket_signatures', 's_order_billingaddress', 's_order_billingaddress_attributes', 's_order_comparisons', 's_order_details', 's_order_details_attributes',
    's_order_documents', 's_order_documents_attributes', 's_order_esd', 's_order_history', 's_order_notes', 's_order_number', 's_order_shippingaddress',
    's_order_shippingaddress_attributes', 's_plugin_recommendations', 's_plugin_schema_version', 's_plugin_widgets_notes', 's_premium_dispatch', 's_premium_dispatch_attributes',
    's_premium_dispatch_categories', 's_premium_dispatch_countries', 's_premium_dispatch_holidays', 's_premium_dispatch_paymentmeans', 's_premium_holidays',
    's_premium_shippingcosts', 's_product_streams', 's_product_streams_articles', 's_product_streams_attributes', 's_product_streams_selection', 's_schema_version',
    's_search_custom_facet', 's_search_custom_sorting', 's_search_fields', 's_search_index', 's_search_keywords', 's_search_tables', 's_sitemap_custom', 's_sitemap_exclude',
    's_statistics_article_impression', 's_statistics_currentusers', 's_statistics_pool', 's_statistics_referer', 's_statistics_search', 's_statistics_visitors', 's_user',
    's_user_addresses', 's_user_addresses_attributes', 's_user_attributes', 's_user_billingaddress', 's_user_billingaddress_attributes', 's_user_shippingaddress',
    's_user_shippingaddress_attributes',
];
