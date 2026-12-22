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
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Shipping\Coverage;
use Nuevo5\AdminApi\Shipping\ShippingMethodDetails;
use Nuevo5\AdminApi\Shipping\ShippingMethodWriter;
use Nuevo5\AdminApi\Shipping\SqlProbe;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shipping methods (docs/backend/shipping-methods.md). Privileges of the resource "shipping" as in the Ext JS backend;
 * own SQL needs "sql_rule" as well.
 */
final class ShippingMethodController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_SQL = 65535;

    public function __construct(
        private readonly Connection $connection,
        private readonly ShippingMethodDetails $details,
        private readonly ShippingMethodWriter $writer,
        private readonly Coverage $coverage,
        private readonly SqlProbe $probe,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'd.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'd.name', searchable: true),
            new ListColumn('comment', 'd.comment', searchable: true),
            new ListColumn('type', 'd.type', ListColumn::TYPE_INTEGER),
            new ListColumn('active', '(d.active = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('position', 'd.position', ListColumn::TYPE_INTEGER),
            new ListColumn('calculation', 'd.calculation', ListColumn::TYPE_INTEGER),
            new ListColumn('shippingFreeFrom', 'd.shippingfree', ListColumn::TYPE_DECIMAL),
            // Also finds shipping methods without a shop or customer group, which apply to all
            new ListColumn('shopId', 'a.id', ListColumn::TYPE_INTEGER, sortable: false, exists: 'FROM s_core_shops a WHERE (d.multishopID IS NULL OR d.multishopID = a.id)', operators: ['eq', 'in']),
            new ListColumn('customerGroupId', 'a.id', ListColumn::TYPE_INTEGER, sortable: false, exists: 'FROM s_core_customergroups a WHERE (d.customergroupID IS NULL OR d.customergroupID = a.id)', operators: ['eq', 'in']),
            new ListColumn('countryId', 'a.countryID', ListColumn::TYPE_INTEGER, sortable: false, exists: 'FROM s_premium_dispatch_countries a WHERE a.dispatchID = d.id', operators: ['eq', 'in']),
            new ListColumn('paymentId', 'a.paymentID', ListColumn::TYPE_INTEGER, sortable: false, exists: 'FROM s_premium_dispatch_paymentmeans a WHERE a.dispatchID = d.id', operators: ['eq', 'in']),
            new ListColumn('countryCount', '(SELECT COUNT(*) FROM s_premium_dispatch_countries c WHERE c.dispatchID = d.id)', ListColumn::TYPE_INTEGER),
            new ListColumn('paymentCount', '(SELECT COUNT(*) FROM s_premium_dispatch_paymentmeans c WHERE c.dispatchID = d.id)', ListColumn::TYPE_INTEGER),
        ], 'type,position,name', 'd.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/shipping-methods/schema', methods: ['GET'], name: 'shipping_methods.schema', acl: 'shipping:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/shipping-methods', methods: ['GET'], name: 'shipping_methods.list', acl: 'shipping:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('versandarten', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'd.id',
                'd.name',
                'd.comment',
                'd.type',
                'd.active',
                'd.position',
                'd.calculation',
                'd.shippingfree',
                'd.multishopID',
                's.name AS shop_name',
                'd.customergroupID',
                'g.description AS group_name',
                '(SELECT COUNT(*) FROM s_premium_dispatch_countries c WHERE c.dispatchID = d.id) AS country_count',
                '(SELECT COUNT(*) FROM s_premium_dispatch_paymentmeans c WHERE c.dispatchID = d.id) AS payment_count',
                '(SELECT COUNT(*) FROM s_premium_shippingcosts c WHERE c.dispatchID = d.id) AS cost_count',
                '(SELECT MIN(c.value) FROM s_premium_shippingcosts c WHERE c.dispatchID = d.id) AS min_cost',
                '(SELECT MAX(c.value) FROM s_premium_shippingcosts c WHERE c.dispatchID = d.id) AS max_cost',
                '(SELECT MAX(c.factor) FROM s_premium_shippingcosts c WHERE c.dispatchID = d.id AND c.factor <> 0) AS factor',
                "(TRIM(COALESCE(d.bind_sql, '')) <> '' OR d.calculation = 3) AS own_sql"
            )
            ->from('s_premium_dispatch', 'd')
            ->leftJoin('d', 's_core_shops', 's', 's.id = d.multishopID')
            ->leftJoin('d', 's_core_customergroups', 'g', 'g.id = d.customergroupID');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $currency = $this->details->currency();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'comment' => (string) $row['comment'],
            'type' => (int) $row['type'],
            'active' => (int) $row['active'] === 1,
            'position' => (int) $row['position'],
            'calculation' => (int) $row['calculation'],
            'shippingFreeFrom' => $row['shippingfree'] !== null ? (float) $row['shippingfree'] : null,
            'shopId' => $row['multishopID'] !== null ? (int) $row['multishopID'] : null,
            'shopName' => $row['shop_name'] !== null ? (string) $row['shop_name'] : null,
            'customerGroupId' => $row['customergroupID'] !== null ? (int) $row['customergroupID'] : null,
            'customerGroupName' => $row['group_name'] !== null ? (string) $row['group_name'] : null,
            'countryCount' => (int) $row['country_count'],
            'paymentCount' => (int) $row['payment_count'],
            'costCount' => (int) $row['cost_count'],
            'minCost' => $row['min_cost'] !== null ? (float) $row['min_cost'] : null,
            'maxCost' => $row['max_cost'] !== null ? (float) $row['max_cost'] : null,
            'hasFactor' => $row['factor'] !== null,
            'ownSql' => (int) $row['own_sql'] === 1,
            'currency' => $currency,
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Active delivery countries and payment methods without a shipping method.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shipping-methods/coverage', methods: ['GET'], name: 'shipping_methods.coverage', acl: 'shipping:read')]
    public function coverage(Request $request, AdminApiContext $context): array
    {
        return $this->coverage->overview();
    }

    /**
     * Tries own SQL without saving anything. Always 200 if the trial could run; "problem" says what is wrong.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shipping-methods/test-sql', methods: ['POST'], name: 'shipping_methods.test_sql', acl: 'shipping:sql_rule')]
    public function testSql(Request $request, AdminApiContext $context): array
    {
        $fields = new BodyFields($body = JsonBody::decode($request), ['kind', 'sql', 'id']);
        $kind = $body['kind'] ?? null;
        if ($kind !== 'condition' && $kind !== 'calculation') {
            $fields->error('kind', $kind === null ? 'required' : 'option');
        }
        $sql = $fields->text('sql', self::MAX_SQL);
        if (!TranslationStore::isStorable($sql)) {
            $fields->error('sql', 'characters');
        }
        $id = $fields->id('id');
        $fields->assertValid();

        return $kind === 'condition' ? $this->probe->condition($sql, $id) : $this->probe->calculation($sql);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shipping-methods/{id}', methods: ['GET'], name: 'shipping_methods.detail', acl: 'shipping:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->details->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/shipping-methods', methods: ['POST'], name: 'shipping_methods.create', acl: 'shipping:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->writer->save(null, JsonBody::decode($request), $context);

        return ResponseFactory::json($this->details->load($id, $context), Response::HTTP_CREATED);
    }

    /**
     * Changes the fields sent. 409 with code "confirm_changes" and the consequences if countries or payment methods are
     * left without a shipping method or product exports use the old name, until "confirmed" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shipping-methods/{id}', methods: ['PUT'], name: 'shipping_methods.update', acl: 'shipping:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->save($id, JsonBody::decode($request), $context);

        return $this->details->load($id, $context);
    }

    /**
     * Inactive copy with everything that belongs to the shipping method, also with own SQL the user may not read.
     */
    #[AdminRoute(path: '/shipping-methods/{id}/duplicate', methods: ['POST'], name: 'shipping_methods.duplicate', acl: 'shipping:create', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $fields = new BodyFields(JsonBody::decode($request), ['name']);
        $name = $fields->text('name', 255);
        if (!TranslationStore::isStorable($name)) {
            $fields->error('name', 'characters');
        }
        $fields->assertValid();
        $copyId = $this->writer->duplicate((int) $request->attributes->get('id'), $name);

        return ResponseFactory::json($this->details->load($copyId, $context), Response::HTTP_CREATED);
    }

    /**
     * Order of all shipping methods in the checkout.
     */
    #[AdminRoute(path: '/shipping-methods/order', methods: ['PUT'], name: 'shipping_methods.order', acl: 'shipping:update')]
    public function order(Request $request, AdminApiContext $context): Response
    {
        $this->writer->order(JsonBody::decode($request)['ids'] ?? null);

        return ResponseFactory::noContent();
    }

    /**
     * ?confirmed=1 accepts that countries or payment methods are left without a shipping method.
     */
    #[AdminRoute(path: '/shipping-methods/{id}', methods: ['DELETE'], name: 'shipping_methods.delete', acl: 'shipping:delete', requirements: self::ID, query: ['force', 'confirmed'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->writer->delete([(int) $request->attributes->get('id')], QueryValue::flag($request, 'force') === true, QueryValue::flag($request, 'confirmed') === true, $context);

        return ResponseFactory::noContent();
    }

    /**
     * Deletes up to 100 shipping methods, all or none.
     */
    #[AdminRoute(path: '/shipping-methods/batch-delete', methods: ['POST'], name: 'shipping_methods.batch_delete', acl: 'shipping:delete')]
    public function batchDelete(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $this->writer->delete(ShippingMethodWriter::batchIds($body['ids'] ?? null), false, ShippingMethodWriter::confirmed($body), $context);

        return ResponseFactory::noContent();
    }
}
