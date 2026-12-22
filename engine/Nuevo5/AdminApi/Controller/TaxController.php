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
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Tax\TaxRuleReader;
use Nuevo5\AdminApi\Tax\TaxRuleResolver;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Datev\OssTaxRules;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Tax\Tax;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Taxes and the check which rule applies (docs/backend/taxes-customer-groups.md). The rules have their own endpoints
 * ({@see TaxRuleController}), so that saving a tax never touches them.
 *
 * Saves with Doctrine as the Ext JS backend does, so events and the search index backlog work as before. Privileges of
 * the resource "config" as for the form "Steuern" there.
 */
final class TaxController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_ID = 2147483647;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly TaxRuleReader $rules,
        private readonly UsageCheck $usageCheck,
        private readonly ContentRefresh $contentRefresh,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 't.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 't.description', searchable: true),
            new ListColumn('rate', 't.tax', ListColumn::TYPE_DECIMAL),
        ], '-rate', 't.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/taxes/schema', methods: ['GET'], name: 'taxes.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/taxes', methods: ['GET'], name: 'taxes.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('steuern', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                't.id',
                't.description',
                't.tax',
                '(SELECT COUNT(*) FROM s_articles a WHERE a.taxID = t.id) AS article_count',
                '(SELECT COUNT(*) FROM s_core_tax_rules r WHERE r.groupID = t.id) AS rule_count',
                '(SELECT COUNT(*) FROM s_core_tax_rules r WHERE r.groupID = t.id AND r.active = 1) AS active_rule_count'
            )
            ->from('s_core_tax', 't');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['description'],
            'rate' => (float) $row['tax'],
            'articleCount' => (int) $row['article_count'],
            'ruleCount' => (int) $row['rule_count'],
            'activeRuleCount' => (int) $row['active_rule_count'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/taxes/{id}', methods: ['GET'], name: 'taxes.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/taxes', methods: ['POST'], name: 'taxes.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $input = self::input(JsonBody::decode($request));
        $tax = new Tax();
        $tax->setName($input['name']);
        $tax->setTax(number_format($input['rate'], 2, '.', ''));
        $this->models->persist($tax);
        $this->models->flush();
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->load((int) $tax->getId()), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/taxes/{id}', methods: ['PUT'], name: 'taxes.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($id, $body): void {
            $stored = $this->stored($id, true);
            $input = self::input(ChangeGuard::check(ChangeGuard::fingerprint($stored), $body) + $stored);
            $tax = $this->tax($id);
            $tax->setName($input['name']);
            $tax->setTax(number_format($input['rate'], 2, '.', ''));
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return $this->load($id);
    }

    /**
     * Deletes a tax with its rules. A tax that is in use answers 409 (code "in_use"); ?force=1 confirms that its rules
     * are deleted as well.
     */
    #[AdminRoute(path: '/taxes/{id}', methods: ['DELETE'], name: 'taxes.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $this->connection->transactional(function () use ($id, $force, $context): void {
            $this->stored($id, true);
            $this->usageCheck->assertDeletable('tax', $id, $force, $context);
            // The rules go with it (cascade), their entries as suggestions for OSS by hand
            $tax = $this->tax($id);
            $this->models->refresh($tax);
            $this->models->remove($tax);
            $this->models->flush();
            $this->connection->executeStatement('DELETE FROM ' . OssTaxRules::TABLE . ' WHERE group_id = ?', [$id]);
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * Which rate applies to a customer of a customer group with a delivery address, and which rule it comes from.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/taxes/{id}/resolve', methods: ['GET'], name: 'taxes.resolve', acl: 'config:read', requirements: self::ID, query: ['countryId', 'customerGroupId', 'stateId'])]
    public function resolve(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $stored = $this->stored($id);
        $customerGroupId = QueryValue::int($request, 'customerGroupId', 0, 0, self::MAX_ID);
        $countryId = QueryValue::int($request, 'countryId', 0, 0, self::MAX_ID);
        $stateId = QueryValue::int($request, 'stateId', 0, 0, self::MAX_ID);

        $errors = [];
        if ($this->connection->fetchOne('SELECT 1 FROM s_core_customergroups WHERE id = ?', [$customerGroupId]) === false) {
            $errors[] = ['field' => 'customerGroupId', 'code' => $customerGroupId === 0 ? 'required' : 'option'];
        }
        $country = $countryId === 0 ? null : $this->connection->fetchAssociative('SELECT id, areaID, taxfree, taxfree_ustid FROM s_core_countries WHERE id = ?', [$countryId]);
        if ($country === false) {
            $errors[] = ['field' => 'countryId', 'code' => 'option'];
        }
        if ($stateId !== 0 && $this->connection->fetchOne('SELECT 1 FROM s_core_countries_states WHERE id = ? AND countryID = ?', [$stateId, $countryId]) === false) {
            $errors[] = ['field' => 'stateId', 'code' => 'option'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $matching = TaxRuleResolver::matching(
            $this->rules->rules($id),
            $customerGroupId,
            \is_array($country) && $country['areaID'] !== null ? (int) $country['areaID'] : null,
            $countryId ?: null,
            $stateId ?: null
        );
        $applied = $matching[0] ?? null;

        return [
            'rate' => $applied['rate'] ?? $stored['rate'],
            'ruleId' => $applied['id'] ?? null,
            // The others match as well, but are less specific
            'matchingRuleIds' => array_column($matching, 'id'),
            'ambiguous' => isset($matching[1]) && $applied !== null && TaxRuleResolver::conditions($matching[1]) === TaxRuleResolver::conditions($applied),
            // Settings of the country that make orders tax-free whatever the rate is
            'countryTaxFree' => \is_array($country) && (int) $country['taxfree'] === 1,
            'countryTaxFreeWithVatId' => \is_array($country) && (int) $country['taxfree_ustid'] === 1,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $stored = $this->stored($id);

        return ['id' => $id] + $stored + [
            'changed' => ChangeGuard::fingerprint($stored),
            'articleCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles WHERE taxID = ?', [$id]),
            // The article import and other interfaces look up a tax by its rate, so two with the same rate are a trap
            'sameRate' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative('SELECT id, description FROM s_core_tax WHERE tax = ? AND id <> ? ORDER BY id', [$stored['rate'], $id])
            ),
            'rules' => $this->rules->describe($id),
        ];
    }

    /**
     * @return array{name: string, rate: float}
     */
    private function stored(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT description, tax FROM s_core_tax WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown tax.');
        }

        return ['name' => (string) $row['description'], 'rate' => (float) $row['tax']];
    }

    private function tax(int $id): Tax
    {
        return $this->models->find(Tax::class, $id) ?? throw ProblemException::notFound('Unknown tax.');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{name: string, rate: float}
     */
    private static function input(array $body): array
    {
        $fields = new BodyFields($body, ['name', 'rate']);
        $input = ['name' => $fields->text('name', 30), 'rate' => $fields->decimal('rate', 0, 100)];
        $fields->assertValid();

        return $input;
    }
}
