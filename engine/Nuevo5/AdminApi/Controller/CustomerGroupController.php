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

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\CustomerGroup\CustomerGroupKeyUsage;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Datev\OssTaxRules;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Shopware\Components\Api\Resource\CustomerGroup as CustomerGroupResource;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer groups (docs/backend/taxes-customer-groups.md): how prices are shown and entered, discount, minimum order value,
 * discounts by basket value and free text fields. Saves with the customer group resource of the REST API.
 *
 * Privileges of the resource "config" as for the form "Kundengruppen" of the Ext JS backend.
 *
 * @phpstan-type Tier array{from: float, discount: float}
 * @phpstan-type Stored array{key: string, name: string, showGross: bool, enterGross: bool, discountActive: bool, discount: float, minimumOrder: float, minimumOrderSurcharge: float, basketDiscounts: list<Tier>}
 */
final class CustomerGroupController
{
    public const ATTRIBUTE_TABLE = 's_core_customergroups_attributes';

    /**
     * A letter first: PHP turns keys of digits only into numbers wherever they are the key of an array
     */
    private const KEY_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]{0,14}$/D';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_AMOUNT = 9999999.99;

    private const MAX_TIERS = 100;

    /**
     * @param Closure(): CustomerGroupResource $customerGroups
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $customerGroups,
        private readonly AttributeForm $attributeForm,
        private readonly CustomerGroupKeyUsage $keyUsage,
        private readonly OssTaxRules $ossTaxRules,
        private readonly UsageCheck $usageCheck,
        private readonly ContentRefresh $contentRefresh,
        private readonly ?ChangeReports $changes = null,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'g.id', ListColumn::TYPE_INTEGER),
            new ListColumn('key', 'g.groupkey', searchable: true),
            new ListColumn('name', 'g.description', searchable: true),
            new ListColumn('showGross', '(g.tax = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('discount', 'IF(g.mode = 1, g.discount, 0)', ListColumn::TYPE_DECIMAL),
            new ListColumn('minimumOrder', 'g.minimumorder', ListColumn::TYPE_DECIMAL),
        ], 'id', 'g.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/customer-groups/schema', methods: ['GET'], name: 'customer_groups.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/customer-groups', methods: ['GET'], name: 'customer_groups.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('kundengruppen', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'g.id',
                'g.groupkey',
                'g.description',
                'g.tax',
                'IF(g.mode = 1, g.discount, 0) AS active_discount',
                'g.minimumorder',
                '(SELECT COUNT(*) FROM s_user u WHERE u.customergroup = g.groupkey) AS customer_count'
            )
            ->from('s_core_customergroups', 'g');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'key' => (string) $row['groupkey'],
            'name' => (string) $row['description'],
            'showGross' => (int) $row['tax'] === 1,
            'discount' => (float) $row['active_discount'],
            'minimumOrder' => (float) $row['minimumorder'],
            'customerCount' => (int) $row['customer_count'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customer-groups/{id}', methods: ['GET'], name: 'customer_groups.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Creates a group. If the shop has suggested tax rules for OSS, the group gets them as well.
     */
    #[AdminRoute(path: '/customer-groups', methods: ['POST'], name: 'customer_groups.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $attributes = $body['attributes'] ?? [];
        unset($body['attributes']);
        $body += [
            'showGross' => true, 'enterGross' => true, 'discountActive' => false, 'discount' => 0,
            'minimumOrder' => 0, 'minimumOrderSurcharge' => 0, 'basketDiscounts' => [],
        ];
        $id = $this->connection->transactional(function () use ($body, $attributes, $context): int {
            [$input, $values] = $this->input(null, null, $body, $attributes, $context);
            $group = ($this->customerGroups)()->create(self::parameters($input));
            $id = (int) $group->getId();
            $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $values);
            $this->ossTaxRules->addCustomerGroup($id, self::userName($context));

            return $id;
        });
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * Changes a group; fields that are not sent keep their value.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customer-groups/{id}', methods: ['PUT'], name: 'customer_groups.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($id, $body, $context): void {
            $stored = $this->stored($id, true);
            $body = ChangeGuard::check(self::fingerprint($stored, $this->attributes($id, $context)), $body);
            $attributes = $body['attributes'] ?? [];
            unset($body['attributes']);
            [$input, $values] = $this->input($id, $stored, $body + $stored, $attributes, $context);
            // Always with the discounts, so that a change of the resource cannot lose them
            ($this->customerGroups)()->update($id, self::parameters($input));
            if ($values !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $values);
            }
        });
        $this->contentRefresh->everything();

        return $this->load($id, $context);
    }

    /**
     * Deletes a group. The default group stays (409, code "default_group"). A group that is in use answers 409 (code
     * "in_use"); ?force=1 confirms that its prices, tax rules and discounts are deleted as well.
     */
    #[AdminRoute(path: '/customer-groups/{id}', methods: ['DELETE'], name: 'customer_groups.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $this->connection->transactional(function () use ($id, $force, $context): void {
            $key = $this->stored($id, true)['key'];
            if (CustomerGroupKeyUsage::isDefault($id, $key)) {
                throw new ProblemException(409, 'Conflict', 'The default customer group cannot be deleted.', 'about:blank', [], null, ['code' => 'default_group']);
            }
            $this->usageCheck->assertDeletable('customer-group', $id, $force, $context);
            ($this->customerGroups)()->delete($id);
            $variants = $this->changes?->ids('SELECT DISTINCT articledetailsID FROM s_articles_prices WHERE pricegroup = ?', [$key]) ?? [];
            $articles = $this->changes?->ids('SELECT DISTINCT articleID FROM s_articles_avoid_customergroups WHERE customergroupID = ?', [$id]) ?? [];
            // Nothing in the database refers to the group, so what belongs to it is removed by hand
            foreach ([
                'DELETE FROM s_articles_prices WHERE pricegroup = :key',
                'DELETE FROM s_article_configurator_template_prices WHERE customer_group_key = :key',
            ] as $sql) {
                $this->connection->executeStatement($sql, ['key' => $key]);
            }
            foreach ([
                'DELETE FROM s_core_customergroups_discounts WHERE groupID = :id',
                'DELETE FROM s_core_pricegroups_discounts WHERE customergroupID = :id',
                'DELETE FROM s_articles_avoid_customergroups WHERE customergroupID = :id',
                'DELETE FROM s_categories_avoid_customergroups WHERE customergroupID = :id',
                'DELETE FROM s_core_tax_rules WHERE customer_groupID = :id',
                'DELETE FROM ' . OssTaxRules::TABLE . ' WHERE customer_group_id = :id',
            ] as $sql) {
                $this->connection->executeStatement($sql, ['id' => $id]);
            }
            $this->changes?->updated(ChangedEntity::Variant, $variants, 'prices');
            $this->changes?->updated(ChangedEntity::Article, $articles, 'customerGroups');
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $stored = $this->stored($id);
        $attributes = $this->attributes($id, $context);
        $isDefault = CustomerGroupKeyUsage::isDefault($id, $stored['key']);
        $keyUsages = $this->keyUsage->find($stored['key']);
        $ruleCounts = $this->connection->fetchAllKeyValue('SELECT customer_groupID, COUNT(*) FROM s_core_tax_rules WHERE active = 1 GROUP BY customer_groupID');

        return ['id' => $id] + $stored + [
            'attributes' => (object) $attributes,
            'changed' => self::fingerprint($stored, $attributes),
            'default' => $isDefault,
            'keyLocked' => $isDefault || $keyUsages !== [],
            'keyUsages' => $keyUsages,
            'customerCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user WHERE customergroup = ?', [$stored['key']]),
            // Customers who asked for this group and wait for their approval
            'pendingCustomerCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user WHERE validation = ?', [$stored['key']]),
            'taxRules' => [
                'active' => (int) ($ruleCounts[$id] ?? 0),
                // Most active rules of another group: a hint that rules of this one are missing
                'activeOfOthers' => max([0, ...array_values(array_map('\intval', array_diff_key($ruleCounts, [$id => true])))]),
            ],
        ];
    }

    /**
     * @return Stored
     */
    private function stored(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_core_customergroups WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown customer group.');
        }

        return [
            'key' => (string) $row['groupkey'],
            'name' => (string) $row['description'],
            'showGross' => (int) $row['tax'] === 1,
            'enterGross' => (int) $row['taxinput'] === 1,
            'discountActive' => (int) $row['mode'] === 1,
            'discount' => (float) $row['discount'],
            'minimumOrder' => (float) $row['minimumorder'],
            'minimumOrderSurcharge' => (float) $row['minimumordersurcharge'],
            'basketDiscounts' => array_map(
                static fn (array $tier): array => ['from' => (float) $tier['basketdiscountstart'], 'discount' => (float) $tier['basketdiscount']],
                $this->connection->fetchAllAssociative('SELECT basketdiscount, basketdiscountstart FROM s_core_customergroups_discounts WHERE groupID = ? ORDER BY basketdiscountstart', [$id])
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(int $id, AdminApiContext $context): array
    {
        return $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $this->attributeFields($context));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attributeFields(AdminApiContext $context): array
    {
        return $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * @param Stored|null          $stored
     * @param array<string, mixed> $body
     *
     * @return array{0: Stored, 1: array<string, mixed>} the group and its free text fields
     */
    private function input(?int $id, ?array $stored, array $body, mixed $attributes, AdminApiContext $context): array
    {
        $fields = new BodyFields($body, ['key', 'name', 'showGross', 'enterGross', 'discountActive', 'discount', 'minimumOrder', 'minimumOrderSurcharge', 'basketDiscounts']);
        $input = [
            'key' => $fields->text('key', 15),
            'name' => $fields->text('name', 30),
            'showGross' => $fields->flag('showGross'),
            'enterGross' => $fields->flag('enterGross'),
            'discountActive' => $fields->flag('discountActive'),
            'discount' => $fields->decimal('discount', 0, 100, 4),
            'minimumOrder' => $fields->decimal('minimumOrder', 0, self::MAX_AMOUNT, 4),
            'minimumOrderSurcharge' => $fields->decimal('minimumOrderSurcharge', 0, self::MAX_AMOUNT, 4),
            'basketDiscounts' => [],
        ];
        $rowErrors = [];
        foreach ($fields->rows('basketDiscounts', ['from', 'discount'], self::MAX_TIERS) as $row) {
            $tier = ['from' => $row->decimal('from', 0, self::MAX_AMOUNT, 4), 'discount' => $row->decimal('discount', 0, 100, 4)];
            if ($row->errors() === [] && \in_array($tier['from'], array_column($input['basketDiscounts'], 'from'), true)) {
                $row->error('from', 'duplicate');
            }
            array_push($rowErrors, ...$row->errors());
            $input['basketDiscounts'][] = $tier;
        }

        if ($input['key'] !== '' && $input['key'] !== ($stored['key'] ?? null)) {
            $this->checkKey($id, $stored['key'] ?? null, $input['key'], $fields);
        }
        $checked = $this->attributeForm->validate($this->attributeFields($context), $attributes, 'attributes.', self::ATTRIBUTE_TABLE, $id, $context);
        $fields->assertValid(array_merge($rowErrors, $checked['errors']));

        return [$input, $checked['values']];
    }

    private function checkKey(?int $id, ?string $stored, string $key, BodyFields $fields): void
    {
        if ($id !== null && $stored !== null && (CustomerGroupKeyUsage::isDefault($id, $stored) || $this->keyUsage->find($stored) !== [])) {
            $fields->error('key', 'key_in_use');
        } elseif (preg_match(self::KEY_PATTERN, $key) !== 1) {
            $fields->error('key', 'key_format');
        } elseif ($this->connection->fetchOne('SELECT 1 FROM s_core_customergroups WHERE groupkey = ? AND id <> ? FOR UPDATE', [$key, (int) $id]) !== false) {
            $fields->error('key', 'taken');
        }
    }

    /**
     * @param Stored $input
     *
     * @return array<string, mixed> parameters of the customer group resource
     */
    private static function parameters(array $input): array
    {
        return [
            'key' => $input['key'],
            'name' => $input['name'],
            'tax' => $input['showGross'],
            'taxInput' => $input['enterGross'],
            'mode' => $input['discountActive'] ? 1 : 0,
            'discount' => $input['discount'],
            'minimumOrder' => $input['minimumOrder'],
            'minimumOrderSurcharge' => $input['minimumOrderSurcharge'],
            'discounts' => array_map(static fn (array $tier): array => ['value' => $tier['from'], 'discount' => $tier['discount']], $input['basketDiscounts']),
        ];
    }

    /**
     * @param Stored               $stored
     * @param array<string, mixed> $attributes
     */
    private static function fingerprint(array $stored, array $attributes): string
    {
        return ChangeGuard::fingerprint($stored + ['attributes' => $attributes]);
    }

    private static function userName(AdminApiContext $context): string
    {
        $identity = $context->getIdentity();
        $name = (string) ($identity->name ?? $identity->username ?? '');

        return $context->getIntegrationTokenId() !== null ? 'API-Token ' . $context->getIntegrationTokenId() . ($name !== '' ? ' (' . $name . ')' : '') : $name;
    }
}
