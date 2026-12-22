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
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Payment\PaymentMethodDetails;
use Nuevo5\AdminApi\Payment\RiskRule;
use Nuevo5\AdminApi\Payment\RiskRuleCatalog;
use Nuevo5\AdminApi\Payment\RiskRuleOptions;
use Nuevo5\AdminApi\Payment\RiskRuleSets;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Risk management: rules that block a payment method (docs/backend/payment-methods.md). Privileges of the resource
 * "riskmanagement" as in the Ext JS backend: read, save and, to remove rules, delete.
 */
final class RiskRuleController
{
    private const ID = ['paymentId' => '[1-9][0-9]{0,9}'];

    /**
     * Names in the answer => kind of the values
     */
    private const OPTIONS = [
        'customerGroups' => RiskRule::CUSTOMER_GROUP,
        'countries' => RiskRule::COUNTRY,
        'zones' => RiskRule::ZONE,
        'shops' => RiskRule::SHOP,
        'currencies' => RiskRule::CURRENCY,
        'articleAttributes' => RiskRule::ARTICLE_ATTRIBUTE,
        'customerAttributes' => RiskRule::CUSTOMER_ATTRIBUTE,
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly RiskRuleSets $rules,
        private readonly RiskRuleCatalog $catalog,
        private readonly RiskRuleOptions $options,
        private readonly PaymentMethodDetails $details,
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
            new ListColumn('ruleCount', PaymentMethodDetails::RISK_RULES, ListColumn::TYPE_INTEGER),
        ], '-active,position,description', 'p.id');
    }

    /**
     * Rules to choose from and the records their values name. Texts of the rules of the shop are in the backend, those of
     * plugins come with the rule.
     *
     * @return array{currency: string, rules: list<array{name: string, group: string, kind: string, label: array{de: string, en: string}|null, sentence: array{de: string, en: string}|null}>, options: array<string, list<array{value: string, label: string}>>}
     */
    #[AdminRoute(path: '/risk-rules/catalog', methods: ['GET'], name: 'risk_rules.catalog', acl: 'riskmanagement:read')]
    public function catalog(Request $request, AdminApiContext $context): array
    {
        return [
            'currency' => $this->details->currency(),
            'rules' => array_map(static fn (RiskRule $rule): array => [
                'name' => $rule->name,
                'group' => $rule->group,
                'kind' => $rule->kind,
                'label' => $rule->label,
                'sentence' => $rule->sentence,
            ], array_values($this->catalog->all())),
            'options' => array_map($this->options->of(...), self::OPTIONS),
        ];
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/risk-rules/schema', methods: ['GET'], name: 'risk_rules.schema', acl: 'riskmanagement:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * All payment methods with the number of their rules.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/risk-rules', methods: ['GET'], name: 'risk_rules.list', acl: 'riskmanagement:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('risikoregeln', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('p.id', 'p.description', 'p.name', 'p.active', 'p.position', PaymentMethodDetails::RISK_RULES . ' AS rule_count')
            ->from('s_core_paymentmeans', 'p');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'description' => (string) $row['description'],
            'name' => (string) $row['name'],
            'active' => (int) $row['active'] === 1,
            'position' => (int) $row['position'],
            'ruleCount' => (int) $row['rule_count'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/risk-rules/{paymentId}', methods: ['GET'], name: 'risk_rules.detail', acl: 'riskmanagement:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->rules->load((int) $request->attributes->get('paymentId'));
    }

    /**
     * Replaces all rules of a payment method.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/risk-rules/{paymentId}', methods: ['PUT'], name: 'risk_rules.update', acl: 'riskmanagement:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $paymentId = (int) $request->attributes->get('paymentId');
        $this->rules->save($paymentId, JsonBody::decode($request), $context);

        return $this->rules->load($paymentId);
    }
}
