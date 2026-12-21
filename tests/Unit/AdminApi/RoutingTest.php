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

namespace Shopware\Tests\Unit\AdminApi;

use InvalidArgumentException;
use LogicException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Routing\RouteLoader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Route attributes, route loading and the configurable paths of the Admin API.
 */
class RoutingTest extends TestCase
{
    public function testRequirementsKeepStaticPathsApart(): void
    {
        $routes = RouteLoader::load(OpenApiDocumentationTest::coreControllers());
        $detail = $routes->get('customers.detail');
        static::assertNotNull($detail);
        static::assertSame('[1-9][0-9]{0,9}', $detail->getRequirement('id'));
        static::assertNull($routes->get('customers.schema')?->getRequirement('id'));
    }

    public function testCoreRoutesHaveAnAclDecision(): void
    {
        $routes = RouteLoader::describe(RouteLoader::load(OpenApiDocumentationTest::coreControllers()));
        $byName = array_column($routes, 'acl', 'name');

        static::assertSame('public', $byName['auth.login']);
        static::assertSame('authenticated', $byName['auth.logout']);
        static::assertSame('authenticated', $byName['me']);
        static::assertSame('authenticated', $byName['menu']);
        static::assertSame('usermanager:read', $byName['integration_tokens.list']);
        static::assertSame('usermanager:create', $byName['integration_tokens.create']);
        static::assertSame('usermanager:delete', $byName['integration_tokens.revoke']);
        static::assertSame('usermanager:read', $byName['roles.list']);
        static::assertSame('config:read', $byName['plugin_config.list']);
        static::assertSame('config:read', $byName['plugin_config.read']);
        static::assertSame('config:update', $byName['plugin_config.update']);
        static::assertSame('authenticated', $byName['attributes.fields']);
        static::assertSame('authenticated', $byName['plugin_migration.create'], 'administrators only, checked in the controller');
        static::assertSame('authenticated', $byName['plugin_migration.install'], 'administrators only, checked in the controller');
        static::assertSame('authenticated', $byName['plugin_migration.activate'], 'administrators only, checked in the controller');
        static::assertSame('pluginmanager:read', $byName['plugins.list']);
        static::assertSame('pluginmanager:read', $byName['plugins.schema']);
        static::assertSame('customer:read', $byName['customers.list']);
        static::assertSame('customer:read', $byName['customers.schema']);
        static::assertSame('customer:read', $byName['customers.filter_options']);
        static::assertSame('customer:delete', $byName['customers.delete']);
        static::assertSame('customer:delete', $byName['customers.delete_many']);
        static::assertSame('customer:read', $byName['customers.form_options']);
        static::assertSame('customer:detail', $byName['customers.detail']);
        static::assertSame('customer:update', $byName['customers.update']);
        static::assertSame('customer:create', $byName['customers.create']);
        static::assertSame('customer:detail', $byName['customers.addresses.list']);
        static::assertSame('customer:update', $byName['customers.addresses.create']);
        static::assertSame('customer:update', $byName['customers.addresses.update']);
        static::assertSame('customer:update', $byName['customers.addresses.delete']);
        // The order list and the chart also check order/read in the controller
        static::assertSame('customer:detail', $byName['customers.orders.list']);
        static::assertSame('customer:detail', $byName['customers.orders.chart']);
        static::assertSame('customer:update', $byName['customers.unlock']);
        static::assertSame('customer:update', $byName['customers.convert_guest']);
        static::assertSame('customer:perform_order', $byName['customers.login_as']);
        static::assertSame('customerstream:read', $byName['customer_streams.list']);
        static::assertSame('customerstream:read', $byName['customer_streams.schema']);
        static::assertSame('customerstream:read', $byName['customer_streams.form_options']);
        static::assertSame('customerstream:read', $byName['customer_streams.detail']);
        static::assertSame('customerstream:read', $byName['customer_streams.preview']);
        static::assertSame('customerstream:read', $byName['customer_streams.customers']);
        static::assertSame('customerstream:save', $byName['customer_streams.create']);
        static::assertSame('customerstream:save', $byName['customer_streams.update']);
        static::assertSame('customerstream:save', $byName['customer_streams.customers.add']);
        static::assertSame('customerstream:save', $byName['customer_streams.customers.remove']);
        static::assertSame('customerstream:delete', $byName['customer_streams.delete']);
        static::assertSame('customerstream:read', $byName['customer_streams.index_state']);
        static::assertSame('customerstream:search_index', $byName['customer_streams.search_index']);
        static::assertSame('customerstream:save', $byName['customer_streams.index']);
        static::assertSame('customerstream:charts', $byName['customer_streams.chart']);
        static::assertSame('customerstream:charts', $byName['customer_streams.chart_per_stream']);
        static::assertSame('order:read', $byName['orders.list']);
        static::assertSame('order:read', $byName['orders.schema']);
        static::assertSame('order:read', $byName['orders.filter_options']);
        static::assertSame('order:read', $byName['orders.positions']);
        static::assertSame('order:read', $byName['orders.documents']);
        static::assertSame('order:delete', $byName['orders.delete']);
        static::assertSame('order:read', $byName['orders.detail']);
        static::assertSame('order:update', $byName['orders.update']);
        static::assertSame('order:read', $byName['orders.history']);
        static::assertSame('order:read', $byName['orders.mail_templates']);
        static::assertSame('order:read', $byName['orders.form_options']);
        static::assertSame('order:update', $byName['orders.status']);
        static::assertSame('order:update', $byName['orders.mail_draft']);
        static::assertSame('order:update', $byName['orders.mail_send']);
        static::assertSame('order:read', $byName['orders.position_options']);
        static::assertSame('order:update', $byName['orders.product_search']);
        static::assertSame('canceledorder:read', $byName['orders.cancelled.schema']);
        static::assertSame('order:update', $byName['orders.batch']);
        static::assertSame('order:read', $byName['orders.documents.merged']);
        static::assertSame('canceledorder:read', $byName['orders.cancelled']);
        static::assertSame('order:update', $byName['orders.cancelled.convert']);
        static::assertSame('order:read', $byName['orders.document_options']);
        static::assertSame('order:update', $byName['orders.documents.create']);
        static::assertSame('order:update', $byName['orders.documents.preview']);
        static::assertSame('order:read', $byName['orders.documents.numbers']);
        static::assertSame('order:read', $byName['orders.documents.file']);
        static::assertSame('order:deleteDocument', $byName['orders.documents.delete']);
        static::assertSame('order:update', $byName['orders.positions.create']);
        static::assertSame('order:update', $byName['orders.positions.update']);
        static::assertSame('order:update', $byName['orders.positions.delete']);
        static::assertSame('order:read', $byName['orders.withdrawals']);
        static::assertSame('articlelist:read', $byName['articles.list']);
        static::assertSame('articlelist:read', $byName['articles.schema']);
        static::assertSame('article:delete', $byName['articles.delete']);
        static::assertSame('article:delete', $byName['articles.delete_many']);
        static::assertSame('article:read', $byName['articles.detail']);
        static::assertSame('article:read', $byName['articles.form_options']);
        static::assertSame('article:read', $byName['articles.number_check']);
        static::assertSame('article:read', $byName['articles.price_history']);
        static::assertSame('article:save', $byName['articles.update']);
        static::assertSame('article:save', $byName['articles.create']);
        static::assertSame('article:save', $byName['articles.duplicate']);
        static::assertSame('article:read', $byName['articles.category_tree']);
        static::assertSame('article:read', $byName['articles.category_search']);
        static::assertSame('article:read', $byName['articles.categories']);
        static::assertSame('article:save', $byName['articles.categories.update']);
        static::assertSame('article:read', $byName['articles.images']);
        static::assertSame('article:save', $byName['articles.images.update']);
        static::assertSame('mediamanager:read', $byName['articles.media']);
        static::assertSame('mediamanager:upload', $byName['articles.media.upload']);
        static::assertSame('article:read', $byName['articles.configurator.groups']);
        static::assertSame('article:save', $byName['articles.configurator.groups.create']);
        static::assertSame('article:save', $byName['articles.configurator.groups.update']);
        static::assertSame('article:delete', $byName['articles.configurator.groups.delete']);
        static::assertSame('article:save', $byName['articles.configurator.options.create']);
        static::assertSame('article:save', $byName['articles.configurator.options.update']);
        static::assertSame('article:delete', $byName['articles.configurator.options.delete']);
        static::assertSame('article:read', $byName['articles.configurator.sets']);
        static::assertSame('article:read', $byName['articles.configurator']);
        static::assertSame('article:save', $byName['articles.configurator.update']);
        static::assertSame('article:save', $byName['articles.configurator.load_set']);
        static::assertSame('article:read', $byName['articles.variants']);
        static::assertSame('article:read', $byName['articles.variants.generation']);
        static::assertSame('article:save', $byName['articles.variants.generate']);
        static::assertSame('article:delete', $byName['articles.variants.delete']);
        static::assertSame('article:delete', $byName['articles.variants.delete_one']);
        static::assertSame('article:read', $byName['articles.variants.detail']);
        static::assertSame('article:save', $byName['articles.variants.update']);
        static::assertSame('article:save', $byName['articles.variants.batch']);
        static::assertSame('article:save', $byName['articles.variants.main']);
        static::assertSame('article:save', $byName['articles.variants.numbers']);
        static::assertSame('article:save', $byName['articles.variants.apply_main_data']);
        // Properties, cross-selling, links, downloads, legal information (C3c7 to C3c9)
        static::assertSame('article:read', $byName['articles.property_groups']);
        static::assertSame('article:read', $byName['articles.property_values']);
        static::assertSame('article:read', $byName['articles.properties']);
        static::assertSame('article:save', $byName['articles.properties.update']);
        static::assertSame('article:read', $byName['articles.cross_selling']);
        static::assertSame('article:save', $byName['articles.cross_selling.update']);
        static::assertSame('article:read', $byName['articles.cross_selling.article_options']);
        static::assertSame('article:read', $byName['articles.cross_selling.stream_options']);
        static::assertSame('article:read', $byName['articles.legal']);
        static::assertSame('article:save', $byName['articles.legal.update']);
        // Translations, SEO and preview in the shop (C3c10)
        static::assertSame('article:read', $byName['articles.translations']);
        static::assertSame('article:read', $byName['articles.translations.shop']);
        static::assertSame('article:save', $byName['articles.translations.shop.update']);
        static::assertSame('article:read', $byName['articles.translations.variants']);
        static::assertSame('article:save', $byName['articles.translations.variants.update']);
        static::assertSame('article:read', $byName['articles.translations.configurator']);
        static::assertSame('article:save', $byName['articles.translations.configurator.update']);
        static::assertSame('article:read', $byName['articles.seo']);
        static::assertSame('article:read', $byName['articles.preview']);
        // C3c11: ESD and statistic
        static::assertSame('article:read', $byName['articles.esd']);
        static::assertSame('article:save', $byName['articles.esd.create']);
        static::assertSame('article:save', $byName['articles.esd.update']);
        static::assertSame('article:save', $byName['articles.esd.delete']);
        static::assertSame('article:read', $byName['articles.esd.serials']);
        static::assertSame('article:save', $byName['articles.esd.serials.add']);
        static::assertSame('article:save', $byName['articles.esd.serials.delete']);
        static::assertSame('article:read', $byName['articles.esd_files']);
        static::assertSame('article:save', $byName['articles.esd_files.upload']);
        static::assertSame('article:read', $byName['articles.esd_files.download']);
        static::assertSame('article:read', $byName['articles.statistic']);
        // Filter builder, filter templates and mass editing (C3c12); running and restoring also check article/save
        static::assertSame('articlelist:read', $byName['articles.filter_fields']);
        static::assertSame('articlelist:read', $byName['articles.filter_templates']);
        static::assertSame('articlelist:createFilters', $byName['articles.filter_templates.create']);
        static::assertSame('articlelist:editFilters', $byName['articles.filter_templates.update']);
        static::assertSame('articlelist:deleteFilters', $byName['articles.filter_templates.delete']);
        static::assertSame('articlelist:read', $byName['articles.mass_edit.fields']);
        static::assertSame('articlelist:read', $byName['articles.mass_edit.preview']);
        static::assertSame('articlelist:read', $byName['articles.mass_edit.runs']);
        static::assertSame('articlelist:read', $byName['articles.mass_edit.runs.detail']);
        static::assertSame('articlelist:doMultiEdit', $byName['articles.mass_edit.runs.create']);
        static::assertSame('articlelist:doMultiEdit', $byName['articles.mass_edit.runs.step']);
        static::assertSame('articlelist:doBackup', $byName['articles.mass_edit.runs.restore']);
        static::assertSame('articlelist:doBackup', $byName['articles.mass_edit.runs.delete']);
        // Pausing a run in the background: doMultiEdit or doBackup, checked in the controller
        static::assertSame('articlelist:read', $byName['articles.mass_edit.runs.pause']);
        // State of the background processing (hint in the backend)
        static::assertSame('authenticated', $byName['background_runs.status']);
        static::assertSame('articlelist:editSingleArticle', $byName['articles.rows.update']);
        // Import and export of articles: own privileges (migration 3180); saving also checks article/save
        static::assertSame('articlelist:read', $byName['articles.import_export.fields']);
        foreach (['templates', 'templates.create', 'templates.update', 'templates.delete', 'example', 'files.create', 'files.analyze', 'runs', 'runs.create', 'runs.detail', 'runs.rows', 'runs.check', 'runs.step', 'runs.restore', 'runs.pause', 'runs.delete'] as $name) {
            static::assertSame('articlelist:import', $byName['articles.import.' . $name], $name);
        }
        foreach (['runs', 'runs.create', 'runs.detail', 'runs.step', 'runs.pause', 'runs.download', 'runs.delete'] as $name) {
            static::assertSame('articlelist:export', $byName['articles.export.' . $name], $name);
        }
        // DATEV export: creating, stepping and cancelling a run also check the privilege of its kind (preview, export, finalize)
        static::assertSame('datev:read', $byName['datev.settings']);
        static::assertSame('datev:settings', $byName['datev.settings.update']);
        static::assertSame('datev:read', $byName['datev.status']);
        static::assertSame('datev:read', $byName['datev.oss']);
        static::assertSame('datev:read', $byName['datev.exports']);
        static::assertSame('datev:unlock', $byName['datev.exports.unlock']);
        static::assertSame('datev:read', $byName['datev.runs']);
        static::assertSame('datev:read', $byName['datev.runs.create']);
        static::assertSame('datev:read', $byName['datev.runs.detail']);
        static::assertSame('datev:read', $byName['datev.runs.step']);
        static::assertSame('datev:read', $byName['datev.runs.cancel']);
        static::assertSame('datev:read', $byName['datev.runs.items']);
        static::assertSame('datev:export', $byName['datev.runs.file']);
        static::assertSame('datev:export', $byName['datev.runs.delete']);
        static::assertSame('datev:read', $byName['datev.oss.rules']);
        static::assertSame('datev:settings', $byName['datev.oss.rules.apply']);
        static::assertSame('datev:settings', $byName['datev.oss.rules.applied']);
        static::assertSame(
            ['/v1/articles', '/v1/articles', '/v1/articles/category-options', '/v1/articles/category-search', '/v1/articles/category-tree', '/v1/articles/configurator/groups', '/v1/articles/configurator/groups', '/v1/articles/configurator/groups/{id}', '/v1/articles/configurator/groups/{id}', '/v1/articles/configurator/groups/{id}/options', '/v1/articles/configurator/options/{id}', '/v1/articles/configurator/options/{id}', '/v1/articles/configurator/sets', '/v1/articles/cross-selling/stream-options', '/v1/articles/delete', '/v1/articles/esd-files', '/v1/articles/esd-files', '/v1/articles/esd-files/download', '/v1/articles/export/runs', '/v1/articles/export/runs', '/v1/articles/export/runs/{id}', '/v1/articles/export/runs/{id}', '/v1/articles/export/runs/{id}/download', '/v1/articles/export/runs/{id}/pause', '/v1/articles/export/runs/{id}/step', '/v1/articles/filter-fields', '/v1/articles/filter-options', '/v1/articles/filter-templates', '/v1/articles/filter-templates', '/v1/articles/filter-templates/{id}', '/v1/articles/filter-templates/{id}', '/v1/articles/form-options', '/v1/articles/import-export/fields', '/v1/articles/import-templates', '/v1/articles/import-templates', '/v1/articles/import-templates/{id}', '/v1/articles/import-templates/{id}', '/v1/articles/import/example', '/v1/articles/import/runs', '/v1/articles/import/runs', '/v1/articles/import/runs/{id}', '/v1/articles/import/runs/{id}', '/v1/articles/import/runs/{id}/check', '/v1/articles/import/runs/{id}/pause', '/v1/articles/import/runs/{id}/restore', '/v1/articles/import/runs/{id}/rows', '/v1/articles/import/runs/{id}/step', '/v1/articles/import/uploads', '/v1/articles/import/uploads/{fileId}', '/v1/articles/mass-edit/fields', '/v1/articles/mass-edit/preview', '/v1/articles/mass-edit/runs', '/v1/articles/mass-edit/runs', '/v1/articles/mass-edit/runs/{id}', '/v1/articles/mass-edit/runs/{id}', '/v1/articles/mass-edit/runs/{id}/pause', '/v1/articles/mass-edit/runs/{id}/restore', '/v1/articles/mass-edit/runs/{id}/step', '/v1/articles/media', '/v1/articles/media', '/v1/articles/number-check', '/v1/articles/property-groups', '/v1/articles/property-values', '/v1/articles/rows/{id}', '/v1/articles/schema', '/v1/articles/{id}', '/v1/articles/{id}', '/v1/articles/{id}', '/v1/articles/{id}/categories', '/v1/articles/{id}/categories', '/v1/articles/{id}/configurator', '/v1/articles/{id}/configurator', '/v1/articles/{id}/configurator/load-set', '/v1/articles/{id}/cross-selling', '/v1/articles/{id}/cross-selling', '/v1/articles/{id}/cross-selling/article-options', '/v1/articles/{id}/duplicate', '/v1/articles/{id}/esd', '/v1/articles/{id}/esd', '/v1/articles/{id}/esd/{esdId}', '/v1/articles/{id}/esd/{esdId}', '/v1/articles/{id}/esd/{esdId}/serials', '/v1/articles/{id}/esd/{esdId}/serials', '/v1/articles/{id}/esd/{esdId}/serials/delete', '/v1/articles/{id}/images', '/v1/articles/{id}/images', '/v1/articles/{id}/legal', '/v1/articles/{id}/legal', '/v1/articles/{id}/preview', '/v1/articles/{id}/price-history', '/v1/articles/{id}/properties', '/v1/articles/{id}/properties', '/v1/articles/{id}/seo', '/v1/articles/{id}/statistic', '/v1/articles/{id}/translations', '/v1/articles/{id}/translations/{shopId}', '/v1/articles/{id}/translations/{shopId}', '/v1/articles/{id}/translations/{shopId}/configurator', '/v1/articles/{id}/translations/{shopId}/configurator', '/v1/articles/{id}/translations/{shopId}/variants', '/v1/articles/{id}/translations/{shopId}/variants', '/v1/articles/{id}/variants', '/v1/articles/{id}/variants/apply-main-data', '/v1/articles/{id}/variants/batch', '/v1/articles/{id}/variants/delete', '/v1/articles/{id}/variants/generate', '/v1/articles/{id}/variants/generation', '/v1/articles/{id}/variants/numbers', '/v1/articles/{id}/variants/{variantId}', '/v1/articles/{id}/variants/{variantId}', '/v1/articles/{id}/variants/{variantId}', '/v1/articles/{id}/variants/{variantId}/main', '/v1/attributes/{table}', '/v1/auth/login', '/v1/auth/logout', '/v1/background-runs/status', '/v1/customer-streams', '/v1/customer-streams', '/v1/customer-streams/chart', '/v1/customer-streams/chart/amount-per-stream', '/v1/customer-streams/form-options', '/v1/customer-streams/index-state', '/v1/customer-streams/preview', '/v1/customer-streams/schema', '/v1/customer-streams/search-index', '/v1/customer-streams/{id}', '/v1/customer-streams/{id}', '/v1/customer-streams/{id}', '/v1/customer-streams/{id}/customers', '/v1/customer-streams/{id}/customers', '/v1/customer-streams/{id}/customers/{customerId}', '/v1/customer-streams/{id}/index', '/v1/customers', '/v1/customers', '/v1/customers/delete', '/v1/customers/filter-options', '/v1/customers/form-options', '/v1/customers/schema', '/v1/customers/{id}', '/v1/customers/{id}', '/v1/customers/{id}', '/v1/customers/{id}/addresses', '/v1/customers/{id}/addresses', '/v1/customers/{id}/addresses/{addressId}', '/v1/customers/{id}/addresses/{addressId}', '/v1/customers/{id}/convert-guest', '/v1/customers/{id}/login-as', '/v1/customers/{id}/orders', '/v1/customers/{id}/orders/chart', '/v1/customers/{id}/unlock', '/v1/datev/exports', '/v1/datev/exports/{id}/unlock', '/v1/datev/oss', '/v1/datev/oss/rules', '/v1/datev/oss/rules/applied', '/v1/datev/oss/rules/apply', '/v1/datev/runs', '/v1/datev/runs', '/v1/datev/runs/{id}', '/v1/datev/runs/{id}', '/v1/datev/runs/{id}/cancel', '/v1/datev/runs/{id}/download/{file}', '/v1/datev/runs/{id}/items', '/v1/datev/runs/{id}/step', '/v1/datev/settings', '/v1/datev/settings', '/v1/datev/status', '/v1/integration-tokens', '/v1/integration-tokens', '/v1/integration-tokens/{id}', '/v1/legal/gpsr/articles', '/v1/legal/gpsr/articles/schema', '/v1/legal/gpsr/status', '/v1/me', '/v1/menu', '/v1/orders', '/v1/orders/batch', '/v1/orders/cancelled', '/v1/orders/cancelled/schema', '/v1/orders/cancelled/{id}/convert', '/v1/orders/document-options', '/v1/orders/documents/merged', '/v1/orders/filter-options', '/v1/orders/form-options', '/v1/orders/mail-templates', '/v1/orders/position-options', '/v1/orders/schema', '/v1/orders/{id}', '/v1/orders/{id}', '/v1/orders/{id}', '/v1/orders/{id}/documents', '/v1/orders/{id}/documents', '/v1/orders/{id}/documents/numbers', '/v1/orders/{id}/documents/preview', '/v1/orders/{id}/documents/{documentId}', '/v1/orders/{id}/documents/{documentId}/e-invoice', '/v1/orders/{id}/documents/{documentId}/e-invoice/xml', '/v1/orders/{id}/documents/{documentId}/file', '/v1/orders/{id}/history', '/v1/orders/{id}/mail', '/v1/orders/{id}/mail', '/v1/orders/{id}/positions', '/v1/orders/{id}/positions', '/v1/orders/{id}/positions/delete', '/v1/orders/{id}/positions/{positionId}', '/v1/orders/{id}/product-search', '/v1/orders/{id}/status', '/v1/orders/{id}/withdrawals', '/v1/plugin-migration/jobs', '/v1/plugin-migration/jobs', '/v1/plugin-migration/jobs/{id}', '/v1/plugin-migration/jobs/{id}', '/v1/plugin-migration/jobs/{id}/activate', '/v1/plugin-migration/jobs/{id}/apply', '/v1/plugin-migration/jobs/{id}/changes', '/v1/plugin-migration/jobs/{id}/consent', '/v1/plugin-migration/jobs/{id}/download', '/v1/plugin-migration/jobs/{id}/install', '/v1/plugins', '/v1/plugins/configurable', '/v1/plugins/schema', '/v1/plugins/{name}/config', '/v1/plugins/{name}/config', '/v1/roles'],
            array_column($routes, 'path')
        );
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function invalidRoutes(): iterable
    {
        yield 'path without slash' => [['path' => 'me', 'methods' => ['GET'], 'name' => 'x', 'acl' => 'public']];
        yield 'no method' => [['path' => '/x', 'methods' => [], 'name' => 'x', 'acl' => 'public']];
        yield 'bad name' => [['path' => '/x', 'methods' => ['GET'], 'name' => 'X-Y', 'acl' => 'public']];
        yield 'empty acl' => [['path' => '/x', 'methods' => ['GET'], 'name' => 'x', 'acl' => '']];
        yield 'acl without privilege' => [['path' => '/x', 'methods' => ['GET'], 'name' => 'x', 'acl' => 'order']];
        yield 'version 0' => [['path' => '/x', 'methods' => ['GET'], 'name' => 'x', 'acl' => 'public', 'version' => 0]];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('invalidRoutes')]
    public function testInvalidRouteAttributeIsRejected(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminRoute(...$arguments);
    }

    public function testDuplicateRouteIsRejected(): void
    {
        $this->expectException(LogicException::class);
        RouteLoader::load([new DuplicateRouteFixture()]);
    }

    public function testDefaultPaths(): void
    {
        $paths = new AdminPaths([]);

        static::assertSame('admin', $paths->getAdminPath());
        static::assertSame('admin-api', $paths->getApiPath());
        static::assertTrue($paths->isApiRequest('/admin-api/v1/me'));
        static::assertTrue($paths->isApiRequest('/admin-api'));
        static::assertFalse($paths->isApiRequest('/admin-apix/v1/me'));
        static::assertFalse($paths->isApiRequest('/admin/'));
        static::assertTrue($paths->isAdminRequest('/admin'));
        static::assertTrue($paths->isAdminRequest('/admin/orders/5'));
        static::assertFalse($paths->isAdminRequest('/admin-api/v1/me'));
        static::assertFalse($paths->isAdminRequest('/administration'));
        static::assertSame('/v1/me', $paths->stripApiPrefix('/admin-api/v1/me'));
        static::assertSame('/', $paths->stripApiPrefix('/admin-api'));
        static::assertSame('/shop/admin-api/', $paths->getApiCookiePath('/shop'));
        static::assertSame('/admin-api/', $paths->getApiCookiePath(''));
        static::assertSame('/shop/backend/', AdminPaths::getLegacyBackendCookiePath('/shop/'));
    }

    public function testConfiguredPaths(): void
    {
        $paths = new AdminPaths(['path' => 'verwaltung', 'api_path' => 'verwaltung-api']);

        static::assertTrue($paths->isApiRequest('/verwaltung-api/v1/me'));
        static::assertFalse($paths->isApiRequest('/admin-api/v1/me'));
        static::assertTrue($paths->isAdminRequest('/verwaltung/'));
        static::assertFalse($paths->isAdminRequest('/admin/'));
    }

    /**
     * @return iterable<string, array{0: array{path?: string, api_path?: string}}>
     */
    public static function invalidPaths(): iterable
    {
        yield 'reserved backend' => [['api_path' => 'backend']];
        yield 'reserved api' => [['path' => 'api']];
        yield 'reserved source directory' => [['path' => 'admin-app']];
        yield 'slash' => [['path' => 'a/b']];
        yield 'upper case' => [['path' => 'Admin']];
        yield 'dot' => [['api_path' => '..']];
        yield 'empty' => [['path' => '']];
        yield 'same paths' => [['path' => 'x1', 'api_path' => 'x1']];
    }

    /**
     * @param array{path?: string, api_path?: string} $config
     */
    #[DataProvider('invalidPaths')]
    public function testInvalidPathIsRejected(array $config): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AdminPaths($config);
    }
}

/**
 * @internal
 */
final class DuplicateRouteFixture
{
    #[AdminRoute(path: '/same', methods: ['GET'], name: 'one', acl: 'public')]
    public function one(): void
    {
    }

    #[AdminRoute(path: '/same', methods: ['GET'], name: 'two', acl: 'public')]
    public function two(): void
    {
    }
}
