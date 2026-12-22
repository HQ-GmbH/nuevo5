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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Payment\FallbackPayment;
use Nuevo5\AdminApi\Payment\PaymentMethodDetails;
use Nuevo5\AdminApi\Payment\PaymentMethodWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payment methods (docs/backend/payment-methods.md). Privileges of the resource "payment" as in the Ext JS backend. The
 * rules that block a payment method have a controller of their own ({@see RiskRuleController}).
 */
final class PaymentMethodController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Rows of an assignment that apply to p: the chosen ones, or all if none is chosen
     */
    private const ASSIGNED = 'FROM %1$s a WHERE (NOT EXISTS (SELECT 1 FROM %2$s n WHERE n.paymentID = p.id) OR EXISTS (SELECT 1 FROM %2$s x WHERE x.paymentID = p.id AND x.%3$s = a.id))';

    public function __construct(
        private readonly Connection $connection,
        private readonly PaymentMethodDetails $details,
        private readonly PaymentMethodWriter $writer,
        private readonly FallbackPayment $fallback,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'p.id', ListColumn::TYPE_INTEGER),
            new ListColumn('description', 'p.description', searchable: true),
            new ListColumn('name', 'p.name', searchable: true),
            new ListColumn('active', '(p.active = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('position', 'p.position', ListColumn::TYPE_INTEGER),
            new ListColumn('owner', PaymentMethodDetails::OWNER, operators: ['eq', 'in']),
            new ListColumn('esdActive', '(p.esdactive = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('mobileInactive', '(p.mobile_inactive = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('surcharge', 'p.surcharge', ListColumn::TYPE_DECIMAL),
            new ListColumn('debitPercent', 'p.debit_percent', ListColumn::TYPE_DECIMAL),
            new ListColumn('riskRuleCount', PaymentMethodDetails::RISK_RULES, ListColumn::TYPE_INTEGER),
            new ListColumn('shippingMethodCount', PaymentMethodDetails::SHIPPING_METHODS, ListColumn::TYPE_INTEGER),
            // Also finds payment methods without an assignment, which apply everywhere
            new ListColumn('countryId', 'a.id', ListColumn::TYPE_INTEGER, sortable: false, exists: \sprintf(self::ASSIGNED, 's_core_countries', 's_core_paymentmeans_countries', 'countryID'), operators: ['eq', 'in']),
            new ListColumn('shopId', 'a.id', ListColumn::TYPE_INTEGER, sortable: false, exists: \sprintf(self::ASSIGNED, 's_core_shops', 's_core_paymentmeans_subshops', 'subshopID'), operators: ['eq', 'in']),
        ], '-active,position,description', 'p.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/payment-methods/schema', methods: ['GET'], name: 'payment_methods.schema', acl: 'payment:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/payment-methods', methods: ['GET'], name: 'payment_methods.list', acl: 'payment:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('zahlungsarten', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'p.id',
                'p.name',
                'p.description',
                'p.active',
                'p.position',
                PaymentMethodDetails::OWNER . ' AS owner',
                'c.label AS plugin',
                'p.esdactive',
                'p.mobile_inactive',
                'p.surcharge',
                'p.debit_percent',
                'p.surchargestring',
                '(SELECT COUNT(DISTINCT pc.countryID) FROM s_core_paymentmeans_countries pc WHERE pc.paymentID = p.id) AS country_count',
                '(SELECT COUNT(DISTINCT ps.subshopID) FROM s_core_paymentmeans_subshops ps WHERE ps.paymentID = p.id) AS shop_count',
                PaymentMethodDetails::RISK_RULES . ' AS rule_count',
                PaymentMethodDetails::SHIPPING_METHODS . ' AS dispatch_count'
            )
            ->from('s_core_paymentmeans', 'p')
            ->leftJoin('p', 's_core_plugins', 'c', 'c.id = p.pluginID');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $fallback = $this->fallback->shops();
        $currency = $this->details->currency();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'description' => (string) $row['description'],
            'active' => (int) $row['active'] === 1,
            'position' => (int) $row['position'],
            'owner' => (string) $row['owner'],
            'plugin' => $row['plugin'] !== null ? (string) $row['plugin'] : null,
            'esdActive' => (int) $row['esdactive'] === 1,
            'mobileInactive' => (int) $row['mobile_inactive'] === 1,
            'surcharge' => (float) $row['surcharge'],
            'debitPercent' => (float) $row['debit_percent'],
            'countrySurcharges' => (string) $row['surchargestring'] !== '',
            'currency' => $currency,
            'countryCount' => (int) $row['country_count'],
            'shopCount' => (int) $row['shop_count'],
            'riskRuleCount' => (int) $row['rule_count'],
            'shippingMethodCount' => (int) $row['dispatch_count'],
            'fallback' => isset($fallback[(int) $row['id']]),
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/payment-methods/{id}', methods: ['GET'], name: 'payment_methods.detail', acl: 'payment:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->details->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/payment-methods', methods: ['POST'], name: 'payment_methods.create', acl: 'payment:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->writer->save(null, JsonBody::decode($request), $context);

        return ResponseFactory::json($this->details->load($id, $context), Response::HTTP_CREATED);
    }

    /**
     * Changes the fields sent. 409 with code "confirm_changes" and the consequences if the last country or shop is taken
     * away or product exports use the old name, until "confirmed" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/payment-methods/{id}', methods: ['PUT'], name: 'payment_methods.update', acl: 'payment:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->save($id, JsonBody::decode($request), $context);

        return $this->details->load($id, $context);
    }

    /**
     * Order of all payment methods in the checkout.
     */
    #[AdminRoute(path: '/payment-methods/order', methods: ['PUT'], name: 'payment_methods.order', acl: 'payment:update')]
    public function order(Request $request, AdminApiContext $context): Response
    {
        $this->writer->order(JsonBody::decode($request)['ids'] ?? null);

        return ResponseFactory::noContent();
    }

    /**
     * Only payment methods an administrator has added. ?force=1 confirms that assignments, risk rules and stored payment
     * data of customers are deleted as well.
     */
    #[AdminRoute(path: '/payment-methods/{id}', methods: ['DELETE'], name: 'payment_methods.delete', acl: 'payment:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->writer->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context);

        return ResponseFactory::noContent();
    }
}
