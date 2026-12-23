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
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Property\PropertyInput;
use Nuevo5\AdminApi\Property\PropertyWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Property\Group;
use Shopware\Models\Property\Option;
use Shopware\Models\Property\Relation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Property sets (docs/admin-api/properties.md): an article has one set, the set says which properties it can have and
 * in which order the shop shows them. Tables: s_filter, assignments in s_filter_relations.
 *
 * @phpstan-type StoredSet array{id: int, name: string, position: int, comparable: bool, sortMode: int}
 */
final class PropertySetController
{
    public const ATTRIBUTE_TABLE = 's_filter_attributes';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Values shown per property in the preview of a set.
     */
    private const EXAMPLES = 8;

    /**
     * Most properties of a set with examples: one query each.
     */
    private const EXAMPLE_GROUPS = 50;

    public function __construct(
        private readonly Connection $connection,
        private readonly PropertyWriter $writer,
        private readonly AttributeForm $attributeForm,
        private readonly UsageCheck $usages,
        private readonly ?ChangeReports $changes = null,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 's.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 's.name', searchable: true),
            new ListColumn('position', 's.position', ListColumn::TYPE_INTEGER),
            new ListColumn('comparable', 's.comparable', ListColumn::TYPE_BOOLEAN),
            new ListColumn('sortMode', 's.sortmode', ListColumn::TYPE_INTEGER),
            new ListColumn('groupCount', '(SELECT COUNT(*) FROM s_filter_relations r WHERE r.groupID = s.id)', ListColumn::TYPE_INTEGER),
            new ListColumn('articleCount', 'COALESCE(used.amount, 0)', ListColumn::TYPE_INTEGER, slowSort: true),
        ], 'position,name', 's.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/property-sets/schema', methods: ['GET'], name: 'properties.sets.schema', acl: 'property:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/property-sets', methods: ['GET'], name: 'properties.sets.list', acl: 'property:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('eigenschaften-sets', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                's.id',
                's.name',
                's.position',
                's.comparable',
                's.sortmode',
                '(SELECT COUNT(*) FROM s_filter_relations r WHERE r.groupID = s.id) AS group_count',
                'COALESCE(used.amount, 0) AS article_count'
            )
            ->from('s_filter', 's')
            ->leftJoin('s', '(SELECT filtergroupID, COUNT(*) AS amount FROM s_articles WHERE filtergroupID IS NOT NULL GROUP BY filtergroupID)', 'used', 'used.filtergroupID = s.id');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(static fn (array $row): array => self::record($row) + [
            'groupCount' => (int) $row['group_count'],
            'articleCount' => (int) $row['article_count'],
        ], $rows), $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/property-sets/{id}', methods: ['GET'], name: 'properties.sets.detail', acl: 'property:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/property-sets', methods: ['POST'], name: 'properties.sets.create', acl: 'property:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $id = $this->writer->transaction(fn (ModelManager $models): int => $this->save($models, null, $body, $context));

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/property-sets/{id}', methods: ['PUT'], name: 'properties.sets.update', acl: 'property:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $articles = $this->writer->transaction(function (ModelManager $models) use ($id, $body, $context): array {
            $stored = $this->row($id, true);
            $this->save($models, $stored, ChangeGuard::check($this->changed($stored, $context), $body, 'The set was changed in the meantime.'), $context);
            $articles = $this->writer->articlesOfSet($id);
            $this->writer->indexArticles($articles);

            return $articles;
        });
        $this->writer->refreshAll($articles !== []);

        return $this->load($id, $context);
    }

    /**
     * Articles keep their values, but have no set afterwards, so the shop shows no properties for them.
     */
    #[AdminRoute(path: '/property-sets/{id}', methods: ['DELETE'], name: 'properties.sets.delete', acl: 'property:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') ?? false;
        $articles = $this->writer->transaction(function (ModelManager $models) use ($id, $force, $context): array {
            $this->row($id, true);
            $this->usages->assertDeletable('property-set', $id, $force, $context);
            $articles = $this->writer->articlesOfSet($id);
            $set = $models->find(Group::class, $id);
            if ($set !== null) {
                $models->remove($set);
                $models->flush();
            }
            $this->connection->executeStatement('UPDATE s_articles SET filtergroupID = NULL WHERE filtergroupID = ?', [$id]);
            $this->changes?->updated(ChangedEntity::Article, $articles, 'propertyGroup');
            $this->writer->deleteTranslations(['propertygroup', self::ATTRIBUTE_TABLE], [$id]);
            $this->writer->indexArticles($articles);

            return $articles;
        });
        $this->writer->refreshAll($articles !== []);

        return ResponseFactory::noContent();
    }

    /**
     * @param StoredSet|null       $stored null for a new set
     * @param array<string, mixed> $body
     */
    private function save(ModelManager $models, ?array $stored, array $body, AdminApiContext $context): int
    {
        $input = PropertyInput::set($body, $stored);
        $errors = $input['errors'];
        $options = [];
        if ($input['groupIds'] !== null && $input['groupIds'] !== []) {
            foreach ($models->getRepository(Option::class)->findBy(['id' => $input['groupIds']]) as $option) {
                $options[(int) $option->getId()] = $option;
            }
            foreach ($input['groupIds'] as $index => $groupId) {
                if (!isset($options[$groupId])) {
                    $errors[] = ['field' => 'groupIds.' . $index, 'code' => 'not_found'];
                }
            }
        }
        $attributes = $this->attributeForm->validate($this->fields($context), $body['attributes'] ?? [], 'attributes.', self::ATTRIBUTE_TABLE, $stored['id'] ?? null, $context);
        $errors = [...$errors, ...$attributes['errors']];
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $set = $stored !== null ? $models->find(Group::class, $stored['id']) : new Group();
        if (!$set instanceof Group) {
            throw ProblemException::notFound('Unknown property set.');
        }
        $set->setName($input['name']);
        $set->setPosition($input['position'] ?? (int) $this->connection->fetchOne('SELECT LEAST(COALESCE(MAX(position) + 1, 0), ' . PropertyInput::MAX_POSITION . ') FROM s_filter'));
        $set->setComparable($input['comparable']);
        $set->setSortMode($input['sortMode']);
        $models->persist($set);
        $models->flush();

        if ($input['groupIds'] !== null) {
            $this->assign($models, $set, array_map(static fn (int $id): Option => $options[$id], $input['groupIds']));
        }
        if ($stored === null || $attributes['values'] !== []) {
            $this->attributeForm->persist(self::ATTRIBUTE_TABLE, (int) $set->getId(), $attributes['values']);
        }

        return (int) $set->getId();
    }

    /**
     * Assigns exactly the given properties in this order.
     *
     * @param list<Option> $options
     */
    private function assign(ModelManager $models, Group $set, array $options): void
    {
        $relations = [];
        foreach ($models->getRepository(Relation::class)->findBy(['groupId' => $set->getId()]) as $relation) {
            $relations[(int) $relation->getOption()?->getId()] = $relation;
        }
        foreach ($options as $position => $option) {
            $relation = $relations[(int) $option->getId()] ?? null;
            unset($relations[(int) $option->getId()]);
            if ($relation === null) {
                $relation = new Relation();
                $relation->setGroup($set);
                $relation->setOption($option);
                $models->persist($relation);
            }
            $relation->setPosition($position);
        }
        foreach ($relations as $relation) {
            $models->remove($relation);
        }
        $models->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $stored = $this->row($id);
        $fields = $this->fields($context);

        return $stored + [
            'articleCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles WHERE filtergroupID = ?', [$id]),
            'groups' => $this->groups($id),
            'attributes' => (object) $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $fields),
            'changed' => $this->changed($stored, $context),
        ];
    }

    /**
     * Assigned properties in the order of the shop, with some of their values for the preview.
     *
     * @return list<array<string, mixed>>
     */
    private function groups(int $setId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT o.id, o.name, o.filterable, o.slider, o.slider_unit, (SELECT COUNT(*) FROM s_filter_values v WHERE v.optionID = o.id) AS value_count
             FROM s_filter_relations r INNER JOIN s_filter_options o ON o.id = r.optionID
             WHERE r.groupID = ? ORDER BY r.position, r.id',
            [$setId]
        );
        $articles = $this->connection->fetchAllKeyValue(
            'SELECT v.optionID, COUNT(DISTINCT a.id) FROM s_articles a INNER JOIN s_filter_articles fa ON fa.articleID = a.id
             INNER JOIN s_filter_values v ON v.id = fa.valueID WHERE a.filtergroupID = ? GROUP BY v.optionID',
            [$setId]
        );
        $groups = [];
        foreach ($rows as $index => $row) {
            $id = (int) $row['id'];
            $examples = $index < self::EXAMPLE_GROUPS
                ? $this->connection->fetchAllAssociative('SELECT value, position FROM s_filter_values WHERE optionID = ? ORDER BY position, id LIMIT ' . self::EXAMPLES, [$id])
                : [];
            $groups[] = [
                'id' => $id,
                'name' => (string) $row['name'],
                'filterable' => (bool) $row['filterable'],
                'slider' => (bool) $row['slider'],
                'sliderUnit' => (string) $row['slider_unit'],
                'valueCount' => (int) $row['value_count'],
                'articleCount' => (int) ($articles[$id] ?? 0),
                'examples' => array_map(static fn (array $example): array => ['value' => (string) $example['value'], 'position' => (int) $example['position']], $examples),
            ];
        }

        return $groups;
    }

    /**
     * @param StoredSet $stored
     */
    private function changed(array $stored, AdminApiContext $context): string
    {
        return ChangeGuard::fingerprint($stored + [
            'groupIds' => array_map(intval(...), $this->connection->fetchFirstColumn('SELECT optionID FROM s_filter_relations WHERE groupID = ? ORDER BY position, id', [$stored['id']])),
            'attributes' => $this->attributeForm->values(self::ATTRIBUTE_TABLE, $stored['id'], $this->fields($context)),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fields(AdminApiContext $context): array
    {
        return $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * @return StoredSet
     */
    private function row(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, name, position, comparable, sortmode FROM s_filter WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown property set.');
        }

        return self::record($row);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return StoredSet
     */
    private static function record(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'position' => (int) $row['position'],
            'comparable' => (bool) $row['comparable'],
            'sortMode' => (int) $row['sortmode'],
        ];
    }
}
