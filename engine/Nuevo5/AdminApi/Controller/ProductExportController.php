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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\ProductExport\ExportDetails;
use Nuevo5\AdminApi\ProductExport\ExportEngine;
use Nuevo5\AdminApi\ProductExport\ExportRuns;
use Nuevo5\AdminApi\ProductExport\ExportWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Product exports for price portals (docs/backend/product-exports.md). Privileges of the resource "productfeed" as in
 * the Ext JS backend; the own filter needs "sqli" as well.
 */
final class ProductExportController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_SQL = 65535;

    public function __construct(
        private readonly Connection $connection,
        private readonly ExportDetails $details,
        private readonly ExportWriter $writer,
        private readonly ExportEngine $engine,
        private readonly ExportRuns $runs,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'e.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'e.name', searchable: true),
            new ListColumn('active', '(e.active = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('fileName', 'e.filename', searchable: true),
            new ListColumn('formatId', 'e.formatID', ListColumn::TYPE_INTEGER),
            new ListColumn('interval', 'e.`interval`', ListColumn::TYPE_INTEGER),
            new ListColumn('shopId', 'e.languageID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('articleCount', 'e.count_articles', ListColumn::TYPE_INTEGER),
            new ListColumn('lastExport', 'e.last_export', ListColumn::TYPE_DATETIME),
        ], 'name', 'e.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/product-exports/schema', methods: ['GET'], name: 'product_exports.schema', acl: 'productfeed:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * Without the address, whose key works like a password.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/product-exports', methods: ['GET'], name: 'product_exports.list', acl: 'productfeed:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('produktexporte', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('e.id', 'e.name', 'e.active', 'e.filename', 'e.formatID', 'e.`interval`', 'e.languageID', 's.name AS shop_name', 'e.count_articles', 'e.last_export', "(TRIM(e.own_filter) <> '') AS own_filter")
            ->from('s_export', 'e')
            ->leftJoin('e', 's_core_shops', 's', 's.id = e.languageID');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'active' => (int) $row['active'] === 1,
            'fileName' => (string) $row['filename'],
            'formatId' => (int) $row['formatID'],
            'interval' => (int) $row['interval'],
            'shopId' => (int) $row['languageID'] ?: null,
            'shopName' => $row['shop_name'] !== null ? (string) $row['shop_name'] : null,
            'articleCount' => (int) $row['count_articles'],
            'lastExport' => ExportDetails::date($row['last_export']),
            'hasOwnFilter' => (int) $row['own_filter'] === 1,
        ], $rows), $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/product-exports/{id}', methods: ['GET'], name: 'product_exports.detail', acl: 'productfeed:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->details->load((int) $request->attributes->get('id'), $context, $request);
    }

    #[AdminRoute(path: '/product-exports', methods: ['POST'], name: 'product_exports.create', acl: 'productfeed:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->writer->save(null, JsonBody::decode($request), $context);

        return ResponseFactory::json($this->details->load($id, $context, $request), Response::HTTP_CREATED);
    }

    /**
     * Changes the fields sent; the address keeps its key.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/product-exports/{id}', methods: ['PUT'], name: 'product_exports.update', acl: 'productfeed:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->save($id, JsonBody::decode($request), $context);

        return $this->details->load($id, $context, $request);
    }

    /**
     * Inactive copy with an address of its own.
     */
    #[AdminRoute(path: '/product-exports/{id}/duplicate', methods: ['POST'], name: 'product_exports.duplicate', acl: 'productfeed:create', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $fields = new BodyFields(JsonBody::decode($request), ['name']);
        $name = $fields->text('name', 255);
        if (!TranslationStore::isStorable($name)) {
            $fields->error('name', 'characters');
        }
        $fields->assertValid();
        $copyId = $this->writer->duplicate((int) $request->attributes->get('id'), $name);

        return ResponseFactory::json($this->details->load($copyId, $context, $request), Response::HTTP_CREATED);
    }

    /**
     * New key for the address. The old address stops working at once.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/product-exports/{id}/renew-key', methods: ['POST'], name: 'product_exports.renew_key', acl: 'productfeed:update', requirements: self::ID)]
    public function renewKey(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->renewKey($id);

        return $this->details->load($id, $context, $request);
    }

    #[AdminRoute(path: '/product-exports/{id}', methods: ['DELETE'], name: 'product_exports.delete', acl: 'productfeed:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->writer->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context);

        return ResponseFactory::noContent();
    }

    /**
     * Generates the file in the background, see GET /v1/background-runs/product_export/{id}.
     */
    #[AdminRoute(path: '/product-exports/{id}/runs', methods: ['POST'], name: 'product_exports.generate', acl: 'productfeed:generate', requirements: self::ID)]
    public function generate(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json(['id' => $this->runs->create((int) $request->attributes->get('id'))], Response::HTTP_CREATED);
    }

    #[AdminRoute(path: '/product-exports/{id}/runs/{runId}/cancel', methods: ['POST'], name: 'product_exports.cancel', acl: 'productfeed:generate', requirements: self::ID + ['runId' => '[1-9][0-9]{0,9}'])]
    public function cancel(Request $request, AdminApiContext $context): Response
    {
        $this->runs->cancel((int) $request->attributes->get('id'), (int) $request->attributes->get('runId'));

        return ResponseFactory::noContent();
    }

    /**
     * Start of the file with ten articles. The body can have changes that are not saved; that needs "update".
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/product-exports/{id}/preview', methods: ['POST'], name: 'product_exports.preview', acl: 'productfeed:read', requirements: self::ID)]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        if ($body !== [] && !$context->isAllowed(ExportDetails::RESOURCE, 'update')) {
            throw ProblemException::forbidden();
        }

        return $this->previewOf((int) $request->attributes->get('id'), $body, $context);
    }

    /**
     * The same for a product export that is not saved yet.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/product-exports/preview', methods: ['POST'], name: 'product_exports.preview_new', acl: 'productfeed:create')]
    public function previewNew(Request $request, AdminApiContext $context): array
    {
        return $this->previewOf(null, JsonBody::decode($request), $context);
    }

    /**
     * Tries an own filter without saving anything. Always 200 if the trial could run; "problem" says what is wrong.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/product-exports/test-sql', methods: ['POST'], name: 'product_exports.test_sql', acl: 'productfeed:sqli')]
    public function testSql(Request $request, AdminApiContext $context): array
    {
        $fields = new BodyFields(JsonBody::decode($request), ['sql', 'id']);
        $sql = $fields->text('sql', self::MAX_SQL);
        if (!TranslationStore::isStorable($sql)) {
            $fields->error('sql', 'characters');
        }
        $id = $fields->id('id');
        $fields->assertValid();

        return $this->engine->tryFilter(['own_filter' => $sql] + ($id !== null ? $this->details->row($id) : ExportEngine::defaults()));
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function previewOf(?int $id, array $body, AdminApiContext $context): array
    {
        $draft = $this->writer->draft($id, $body, $context);

        return $this->engine->preview($draft['row'], $draft['lists'], $draft['ownFilter'], ExportDetails::mayUseSql($context));
    }
}
