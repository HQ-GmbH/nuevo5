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
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Customer\Group as CustomerGroup;
use Shopware\Models\Price\Discount;
use Shopware\Models\Price\Group;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Price groups (docs/backend/taxes-customer-groups.md): discounts by quantity per customer group for all articles that have
 * the price group. Saves with Doctrine as the Ext JS backend does.
 *
 * Privileges of the resource "config" as for the form "Preisgruppen" there.
 *
 * @phpstan-type Tier array{customerGroupId: int, from: float, discount: float}
 */
final class PriceGroupController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_QUANTITY = 1000000;

    private const MAX_TIERS = 1000;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly UsageCheck $usageCheck,
        private readonly ContentRefresh $contentRefresh,
        private readonly ?ChangeReports $changes = null,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'p.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'p.description', searchable: true),
        ], 'name', 'p.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/price-groups/schema', methods: ['GET'], name: 'price_groups.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/price-groups', methods: ['GET'], name: 'price_groups.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('preisgruppen', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'p.id',
                'p.description',
                '(SELECT COUNT(*) FROM s_core_pricegroups_discounts d WHERE d.groupID = p.id) AS discount_count',
                '(SELECT MAX(d.discount) FROM s_core_pricegroups_discounts d WHERE d.groupID = p.id) AS highest_discount',
                '(SELECT COUNT(*) FROM s_articles a WHERE a.pricegroupID = p.id AND a.pricegroupActive = 1) AS article_count'
            )
            ->from('s_core_pricegroups', 'p');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['description'],
            'discountCount' => (int) $row['discount_count'],
            'highestDiscount' => $row['highest_discount'] !== null ? (float) $row['highest_discount'] : null,
            'articleCount' => (int) $row['article_count'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/price-groups/{id}', methods: ['GET'], name: 'price_groups.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/price-groups', methods: ['POST'], name: 'price_groups.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request) + ['discounts' => []];
        $id = $this->connection->transactional(function () use ($body): int {
            $input = $this->input($body);
            $group = new Group();
            $this->models->persist($group);
            $this->save($group, $input);

            return (int) $group->getId();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->load($id), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/price-groups/{id}', methods: ['PUT'], name: 'price_groups.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($id, $body): void {
            $stored = $this->stored($id, true);
            $this->save($this->group($id), $this->input(ChangeGuard::check(ChangeGuard::fingerprint($stored), $body) + $stored));
        });
        $this->contentRefresh->everything();

        return $this->load($id);
    }

    /**
     * Deletes a price group with its discounts; 409 (code "in_use") while articles have it.
     */
    #[AdminRoute(path: '/price-groups/{id}', methods: ['DELETE'], name: 'price_groups.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $this->connection->transactional(function () use ($id, $force, $context): void {
            $this->stored($id, true);
            $this->usageCheck->assertDeletable('price-group', $id, $force, $context);
            // Articles that had it switched off would otherwise refer to a missing record
            $articles = $this->changes?->ids('SELECT id FROM s_articles WHERE pricegroupID = ? AND pricegroupActive = 0', [$id]) ?? [];
            $this->connection->executeStatement('UPDATE s_articles SET pricegroupID = NULL WHERE pricegroupID = ? AND pricegroupActive = 0', [$id]);
            $this->changes?->updated(ChangedEntity::Article, $articles, 'priceGroup');
            $this->models->remove($this->group($id));
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * Rows that stay keep their ID. Removed rows are written first, because the database allows a quantity only once
     * per customer group and Doctrine would insert before it deletes.
     *
     * @param array{name: string, discounts: list<Tier>} $input
     */
    private function save(Group $group, array $input): void
    {
        $group->setName($input['name']);
        $wanted = [];
        foreach ($input['discounts'] as $tier) {
            $wanted[self::tierKey($tier['customerGroupId'], $tier['from'])] = $tier;
        }
        foreach ($group->getDiscounts()->toArray() as $discount) {
            $key = self::tierKey((int) $discount->getCustomerGroup()?->getId(), (float) $discount->getStart());
            if (isset($wanted[$key])) {
                $discount->setDiscount($wanted[$key]['discount']);
                unset($wanted[$key]);
            } else {
                $group->getDiscounts()->removeElement($discount);
            }
        }
        $this->models->flush();

        foreach ($wanted as $tier) {
            $discount = new Discount();
            $discount->setGroup($group);
            $discount->setCustomerGroup($this->models->find(CustomerGroup::class, $tier['customerGroupId']) ?? throw ProblemException::notFound('Unknown customer group.'));
            $discount->setStart($tier['from']);
            $discount->setDiscount($tier['discount']);
            $this->models->persist($discount);
        }
        $this->models->flush();
        // The next load shall see the new rows
        $this->models->refresh($group);
    }

    private static function tierKey(int $customerGroupId, float $from): string
    {
        return $customerGroupId . '-' . $from;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $stored = $this->stored($id);

        return ['id' => $id] + $stored + [
            'changed' => ChangeGuard::fingerprint($stored),
            'articleCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles WHERE pricegroupID = ? AND pricegroupActive = 1', [$id]),
        ];
    }

    /**
     * @return array{name: string, discounts: list<Tier>}
     */
    private function stored(int $id, bool $lock = false): array
    {
        $name = $this->connection->fetchOne('SELECT description FROM s_core_pricegroups WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($name === false) {
            throw ProblemException::notFound('Unknown price group.');
        }

        return [
            'name' => (string) $name,
            // Discounts of customer groups that no longer exist have no effect and are removed with the next saving
            'discounts' => array_map(
                static fn (array $row): array => ['customerGroupId' => (int) $row['customergroupID'], 'from' => (float) $row['discountstart'], 'discount' => (float) $row['discount']],
                $this->connection->fetchAllAssociative(
                    'SELECT d.customergroupID, d.discountstart, d.discount FROM s_core_pricegroups_discounts d
                     INNER JOIN s_core_customergroups g ON g.id = d.customergroupID
                     WHERE d.groupID = ? ORDER BY d.customergroupID, d.discountstart',
                    [$id]
                )
            ),
        ];
    }

    private function group(int $id): Group
    {
        return $this->models->find(Group::class, $id) ?? throw ProblemException::notFound('Unknown price group.');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{name: string, discounts: list<Tier>}
     */
    private function input(array $body): array
    {
        $fields = new BodyFields($body, ['name', 'discounts']);
        $input = ['name' => $fields->text('name', 30), 'discounts' => []];
        $customerGroups = array_map('\intval', $this->connection->fetchFirstColumn('SELECT id FROM s_core_customergroups'));
        $errors = [];
        $seen = [];
        foreach ($fields->rows('discounts', ['customerGroupId', 'from', 'discount'], self::MAX_TIERS) as $row) {
            $tier = [
                'customerGroupId' => (int) $row->id('customerGroupId', true),
                // Whole numbers: the shop compares with the quantity in the basket
                'from' => $row->decimal('from', 1, self::MAX_QUANTITY, 0),
                'discount' => $row->decimal('discount', 0, 100, 4),
            ];
            if ($tier['customerGroupId'] > 0 && !\in_array($tier['customerGroupId'], $customerGroups, true)) {
                $row->error('customerGroupId', 'option');
            }
            $key = self::tierKey($tier['customerGroupId'], $tier['from']);
            if ($row->errors() === [] && isset($seen[$key])) {
                $row->error('from', 'duplicate');
            }
            $seen[$key] = true;
            array_push($errors, ...$row->errors());
            $input['discounts'][] = $tier;
        }
        $fields->assertValid($errors);

        return $input;
    }
}
