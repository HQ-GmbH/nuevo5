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

use Doctrine\DBAL\ArrayParameterType;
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
use Nuevo5\Components\PropertySlider\PropertyNumbers;
use Nuevo5\Components\PropertySlider\PropertySliders;
use Nuevo5\Components\PropertySlider\PropertySliderSettings;
use Shopware\Bundle\ESIndexingBundle\Subscriber\ORMBacklogSubscriber;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Property\Option;
use Shopware\Models\Property\Value;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Properties, e.g. "Colour" (docs/admin-api/properties.md), and the order of their values. A property can be in several
 * sets. Table: s_filter_options.
 *
 * @phpstan-type StoredGroup array{id: int, name: string, filterable: bool, slider: bool, sliderUnit: string, sliderDigits: int, sliderStep: float|null}
 * @phpstan-type NumbersAnswer array{changed: string, withNumber: int, withoutNumber: int, range: array{min: float, max: float, step: float}|null, data: list<array{id: int, value: string, articleCount: int, reason: string|null, suggestion: float|null}>}
 * @phpstan-type OrderedValue array{id: int, value: string, position: int}
 */
final class PropertyGroupController
{
    public const ATTRIBUTE_TABLE = 's_filter_options_attributes';

    /**
     * Values the order is answered with. Longer lists are sorted with "sort" and "move".
     */
    public const MAX_ORDER = 1000;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly PropertyWriter $writer,
        private readonly AttributeForm $attributeForm,
        private readonly UsageCheck $usages,
        private readonly PropertySliders $sliders,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'o.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'o.name', searchable: true),
            new ListColumn('filterable', 'o.filterable', ListColumn::TYPE_BOOLEAN),
            new ListColumn('slider', 'o.slider', ListColumn::TYPE_BOOLEAN),
            new ListColumn('sliderUnit', 'o.slider_unit'),
            new ListColumn('sliderDigits', 'o.slider_digits', ListColumn::TYPE_INTEGER),
            new ListColumn('sliderStep', 'o.slider_step', ListColumn::TYPE_DECIMAL),
            new ListColumn('valueCount', '(SELECT COUNT(*) FROM s_filter_values v WHERE v.optionID = o.id)', ListColumn::TYPE_INTEGER, slowSort: true),
            new ListColumn('setCount', '(SELECT COUNT(*) FROM s_filter_relations r WHERE r.optionID = o.id)', ListColumn::TYPE_INTEGER, slowSort: true),
        ], 'name', 'o.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/property-groups/schema', methods: ['GET'], name: 'properties.groups.schema', acl: 'property:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/property-groups', methods: ['GET'], name: 'properties.groups.list', acl: 'property:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('eigenschaften', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'o.id',
                'o.name',
                'o.filterable',
                'o.slider',
                'o.slider_unit',
                'o.slider_digits',
                'o.slider_step',
                '(SELECT COUNT(*) FROM s_filter_values v WHERE v.optionID = o.id) AS value_count',
                '(SELECT COUNT(*) FROM s_filter_relations r WHERE r.optionID = o.id) AS set_count'
            )
            ->from('s_filter_options', 'o');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(static fn (array $row): array => self::record($row) + [
            'valueCount' => (int) $row['value_count'],
            'setCount' => (int) $row['set_count'],
        ], $rows), $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/property-groups/{id}', methods: ['GET'], name: 'properties.groups.detail', acl: 'property:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/property-groups', methods: ['POST'], name: 'properties.groups.create', acl: 'property:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $id = $this->writer->transaction(function (ModelManager $models) use ($body, $context): int {
            $id = $this->save($models, null, $body, $context);
            $this->writer->indexGroup($id, ORMBacklogSubscriber::EVENT_PROPERTY_GROUP_INSERTED);

            return $id;
        });

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/property-groups/{id}', methods: ['PUT'], name: 'properties.groups.update', acl: 'property:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->writer->transaction(function (ModelManager $models) use ($id, $body, $context): void {
            $stored = $this->row($id, true);
            $this->save($models, $stored, ChangeGuard::check($this->changed($stored, $context), $body, 'The property was changed in the meantime.'), $context);
            $this->writer->indexGroup($id);
        });
        $this->writer->refreshAll($this->isUsed($id));

        return $this->load($id, $context);
    }

    /**
     * Deletes the property with its values, from all sets and articles.
     */
    #[AdminRoute(path: '/property-groups/{id}', methods: ['DELETE'], name: 'properties.groups.delete', acl: 'property:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') ?? false;
        $articles = $this->writer->transaction(function (ModelManager $models) use ($id, $force, $context): array {
            $this->row($id, true);
            $this->usages->assertDeletable('property-group', $id, $force, $context);
            $articles = $this->writer->articlesOfGroup($id);
            $values = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_filter_values WHERE optionID = ?', [$id]));
            $group = $models->find(Option::class, $id);
            if ($group !== null) {
                $models->remove($group);
                $models->flush();
            }
            $this->writer->deleteTranslations(['propertyoption', self::ATTRIBUTE_TABLE], [$id]);
            $this->writer->deleteTranslations(['propertyvalue', PropertyValueController::ATTRIBUTE_TABLE], $values);
            $this->writer->indexArticles($articles);
            $this->writer->indexGroup($id, ORMBacklogSubscriber::EVENT_PROPERTY_GROUP_DELETED);

            return $articles;
        });
        $this->writer->refreshAll($articles !== []);

        return ResponseFactory::noContent();
    }

    /**
     * Order of the values, used by sets that sort by position. "data" holds at most the first 1000 values.
     *
     * @return array{changed: string, total: int, data: list<array{id: int, value: string}>}
     */
    #[AdminRoute(path: '/property-groups/{id}/values/order', methods: ['GET'], name: 'properties.values.order', acl: 'property:read', requirements: self::ID)]
    public function order(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->row($id);

        return self::orderAnswer($this->values($id));
    }

    /**
     * @return array{changed: string, total: int, data: list<array{id: int, value: string}>}
     */
    #[AdminRoute(path: '/property-groups/{id}/values/order', methods: ['PUT'], name: 'properties.values.reorder', acl: 'property:update', requirements: self::ID)]
    public function reorder(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $values = $this->writer->transaction(function () use ($id, $body): array {
            $this->row($id, true);
            $values = $this->values($id);
            $input = PropertyInput::order(ChangeGuard::check(self::orderFingerprint($values), $body, 'The values were changed in the meantime.'), $values);
            if ($input['errors'] !== []) {
                throw ProblemException::invalidFields($input['errors']);
            }
            $this->storeOrder($values, $input['ids']);
            $this->writer->indexGroup($id);

            return $this->values($id);
        });
        $this->writer->refreshAll($this->isUsed($id));

        return self::orderAnswer($values);
    }

    /**
     * Numbers of the values for the slider: how many values have one, the range of the slider, and the values without
     * a number, at most the first 1000.
     *
     * @return NumbersAnswer
     */
    #[AdminRoute(path: '/property-groups/{id}/values/numbers', methods: ['GET'], name: 'properties.values.numbers', acl: 'property:read', requirements: self::ID)]
    public function numbers(Request $request, AdminApiContext $context): array
    {
        return $this->numbersAnswer($this->row((int) $request->attributes->get('id')));
    }

    /**
     * Saves numbers for several values.
     *
     * @return NumbersAnswer
     */
    #[AdminRoute(path: '/property-groups/{id}/values/numbers', methods: ['PUT'], name: 'properties.values.number', acl: 'property:update', requirements: self::ID)]
    public function saveNumbers(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->writer->transaction(function (ModelManager $models) use ($id, $body): void {
            $this->row($id, true);
            $rows = $this->numberRows($id, true);
            $input = PropertyInput::numbers(ChangeGuard::check(ChangeGuard::fingerprint($rows), $body, 'The values were changed in the meantime.'), array_map(intval(...), array_column($rows, 'id')));
            if ($input['errors'] !== []) {
                throw ProblemException::invalidFields($input['errors']);
            }
            foreach (array_chunk($input['numbers'], 200, true) as $chunk) {
                foreach ($models->getRepository(Value::class)->findBy(['id' => array_keys($chunk)]) as $value) {
                    $value->setNumericValue($chunk[$value->getId()]);
                }
                $models->flush();
            }
        });
        $this->writer->refreshAll($this->isUsed($id));

        return $this->numbersAnswer($this->row($id));
    }

    /**
     * Only the positions that change, in one statement per 500 values.
     *
     * @param list<OrderedValue> $values
     * @param list<int>          $ids
     */
    private function storeOrder(array $values, array $ids): void
    {
        $changes = array_diff_assoc(array_flip($ids), array_column($values, 'position', 'id'));
        foreach (array_chunk($changes, 500, true) as $chunk) {
            $cases = '';
            foreach ($chunk as $id => $position) {
                $cases .= sprintf(' WHEN %d THEN %d', $id, $position);
            }
            $this->connection->executeStatement('UPDATE s_filter_values SET position = CASE id' . $cases . ' END WHERE id IN (' . implode(',', array_keys($chunk)) . ')');
        }
    }

    /**
     * @param StoredGroup|null     $stored null for a new property
     * @param array<string, mixed> $body
     */
    private function save(ModelManager $models, ?array $stored, array $body, AdminApiContext $context): int
    {
        $input = PropertyInput::group($body, $stored);
        $attributes = $this->attributeForm->validate($this->fields($context), $body['attributes'] ?? [], 'attributes.', self::ATTRIBUTE_TABLE, $stored['id'] ?? null, $context);
        $errors = [...$input['errors'], ...$attributes['errors']];
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $group = $stored !== null ? $models->find(Option::class, $stored['id']) : new Option();
        if (!$group instanceof Option) {
            throw ProblemException::notFound('Unknown property.');
        }
        $group->setName($input['name']);
        $group->setFilterable($input['filterable']);
        $group->setSlider($input['slider']);
        $group->setSliderUnit($input['sliderUnit']);
        $group->setSliderDigits($input['sliderDigits']);
        $group->setSliderStep($input['sliderStep']);
        $models->persist($group);
        $models->flush();
        if ($stored === null || $attributes['values'] !== []) {
            $this->attributeForm->persist(self::ATTRIBUTE_TABLE, (int) $group->getId(), $attributes['values']);
        }

        return (int) $group->getId();
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $stored = $this->row($id);

        return $stored + [
            'valueCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_filter_values WHERE optionID = ?', [$id]),
            'sets' => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'sortMode' => (int) $row['sortmode']], $this->connection->fetchAllAssociative(
                'SELECT s.id, s.name, s.sortmode FROM s_filter_relations r INNER JOIN s_filter s ON s.id = r.groupID WHERE r.optionID = ? ORDER BY s.position, s.name, s.id',
                [$id]
            )),
            'attributes' => (object) $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $this->fields($context)),
            'changed' => $this->changed($stored, $context),
        ];
    }

    private function isUsed(int $id): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_filter_values v INNER JOIN s_filter_articles a ON a.valueID = v.id WHERE v.optionID = ? LIMIT 1', [$id]) !== false;
    }

    /**
     * @return list<OrderedValue>
     */
    private function values(int $id): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'value' => (string) $row['value'], 'position' => (int) $row['position']],
            $this->connection->fetchAllAssociative('SELECT id, value, position FROM s_filter_values WHERE optionID = ? ORDER BY position, id', [$id])
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function numberRows(int $id, bool $lock = false): array
    {
        return $this->connection->fetchAllAssociative('SELECT id, value, numeric_value FROM s_filter_values WHERE optionID = ? ORDER BY id' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    }

    /**
     * @param StoredGroup $group
     *
     * @return NumbersAnswer
     */
    private function numbersAnswer(array $group): array
    {
        $rows = $this->numberRows($group['id']);
        $numbers = PropertyNumbers::of(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'value' => (string) $row['value'],
            'number' => $row['numeric_value'] !== null ? (float) $row['numeric_value'] : null,
        ], $rows), $group['sliderUnit']);
        $found = [];
        $without = [];
        foreach ($rows as $row) {
            $number = $numbers[(int) $row['id']];
            if ($number['number'] !== null) {
                $found[] = $number['number'];
            } else {
                $without[] = ['id' => (int) $row['id'], 'value' => (string) $row['value'], 'reason' => $number['reason'], 'suggestion' => $number['suggestion']];
            }
        }
        usort($without, static fn (array $a, array $b): int => strnatcasecmp($a['value'], $b['value']) ?: $a['id'] <=> $b['id']);
        $data = \array_slice($without, 0, PropertyInput::MAX_NUMBERS);
        $articles = $data !== [] ? $this->connection->fetchAllKeyValue(
            'SELECT valueID, COUNT(*) FROM s_filter_articles WHERE valueID IN (?) GROUP BY valueID',
            [array_column($data, 'id')],
            [ArrayParameterType::INTEGER]
        ) : [];
        $settings = new PropertySliderSettings($group['id'], $group['sliderUnit'], $group['sliderUnit'], $group['sliderDigits'], $group['sliderStep']);

        return [
            'changed' => ChangeGuard::fingerprint($rows),
            'withNumber' => \count($found),
            'withoutNumber' => \count($without),
            // The shop shows a slider only for at least two different numbers
            'range' => $found !== [] && min($found) < max($found) ? $settings->range(min($found), max($found)) : null,
            'data' => array_map(static fn (array $value): array => $value + ['articleCount' => (int) ($articles[$value['id']] ?? 0)], $data),
        ];
    }

    /**
     * @param list<OrderedValue> $values
     */
    private static function orderFingerprint(array $values): string
    {
        return ChangeGuard::fingerprint(array_column($values, 'id'));
    }

    /**
     * @param list<OrderedValue> $values
     *
     * @return array{changed: string, total: int, data: list<array{id: int, value: string}>}
     */
    private static function orderAnswer(array $values): array
    {
        return [
            'changed' => self::orderFingerprint($values),
            'total' => \count($values),
            'data' => array_map(static fn (array $value): array => ['id' => $value['id'], 'value' => $value['value']], \array_slice($values, 0, self::MAX_ORDER)),
        ];
    }

    /**
     * @param StoredGroup $stored
     */
    private function changed(array $stored, AdminApiContext $context): string
    {
        return ChangeGuard::fingerprint($stored + ['attributes' => $this->attributeForm->values(self::ATTRIBUTE_TABLE, $stored['id'], $this->fields($context))]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fields(AdminApiContext $context): array
    {
        return $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * @return StoredGroup
     */
    private function row(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, name, filterable, slider, slider_unit, slider_digits, slider_step FROM s_filter_options WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown property.');
        }

        return self::record($row);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return StoredGroup
     */
    private static function record(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'filterable' => (bool) $row['filterable'],
            'slider' => (bool) $row['slider'],
            'sliderUnit' => (string) $row['slider_unit'],
            'sliderDigits' => (int) $row['slider_digits'],
            'sliderStep' => $row['slider_step'] !== null ? (float) $row['slider_step'] : null,
        ];
    }
}
