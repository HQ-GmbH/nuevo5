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
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Property\PropertyInput;
use Nuevo5\AdminApi\Property\PropertyWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\PropertySlider\PropertySliders;
use Shopware\Bundle\ESIndexingBundle\Subscriber\ORMBacklogSubscriber;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Media\Media;
use Shopware\Models\Property\Option;
use Shopware\Models\Property\Value;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Values of properties, e.g. "red" (docs/admin-api/properties.md). Table: s_filter_values. A property has every text
 * only once.
 *
 * @phpstan-type StoredValue array{id: int, groupId: int, value: string, position: int, mediaId: int|null, manualNumber: float|null}
 */
final class PropertyValueController
{
    public const ATTRIBUTE_TABLE = 's_filter_values_attributes';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const ARTICLE_COUNT = '(SELECT COUNT(*) FROM s_filter_articles a WHERE a.valueID = v.id)';

    public function __construct(
        private readonly Connection $connection,
        private readonly PropertyWriter $writer,
        private readonly AttributeForm $attributeForm,
        private readonly UsageCheck $usages,
        private readonly MediaLibrary $media,
        private readonly RecordFieldChecker $recordChecker,
        private readonly PropertySliders $sliders,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'v.id', ListColumn::TYPE_INTEGER),
            new ListColumn('value', 'v.value', searchable: true),
            new ListColumn('groupId', 'v.optionID', ListColumn::TYPE_INTEGER),
            new ListColumn('group', 'o.name'),
            new ListColumn('position', 'v.position', ListColumn::TYPE_INTEGER),
            new ListColumn('manualNumber', 'v.numeric_value', ListColumn::TYPE_DECIMAL),
            new ListColumn('articleCount', self::ARTICLE_COUNT, ListColumn::TYPE_INTEGER, slowSort: true),
        ], 'group,position', 'v.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/property-values/schema', methods: ['GET'], name: 'properties.values.schema', acl: 'property:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/property-values', methods: ['GET'], name: 'properties.values.list', acl: 'property:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('eigenschaften-werte', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('v.id', 'v.optionID', 'v.value', 'v.position', 'v.media_id', 'v.numeric_value', 'o.name AS group_name', self::ARTICLE_COUNT . ' AS article_count')
            ->from('s_filter_values', 'v')
            ->innerJoin('v', 's_filter_options', 'o', 'o.id = v.optionID');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result($this->present($rows), $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/property-values/{id}', methods: ['GET'], name: 'properties.values.detail', acl: 'property:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/property-values', methods: ['POST'], name: 'properties.values.create', acl: 'property:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $id = $this->write(fn (ModelManager $models): int => $this->save($models, null, $body, $context));

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/property-values/{id}', methods: ['PUT'], name: 'properties.values.update', acl: 'property:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->write(function (ModelManager $models) use ($id, $body, $context): int {
            $stored = $this->row($id, true);

            return $this->save($models, $stored, ChangeGuard::check($this->changed($stored, $context), $body, 'The value was changed in the meantime.'), $context);
        });
        $this->writer->refreshAll($this->writer->articlesOfValue($id) !== []);

        return $this->load($id, $context);
    }

    /**
     * Deletes the value, also from the articles.
     */
    #[AdminRoute(path: '/property-values/{id}', methods: ['DELETE'], name: 'properties.values.delete', acl: 'property:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') ?? false;
        $articles = $this->writer->transaction(function (ModelManager $models) use ($id, $force, $context): array {
            $stored = $this->row($id, true);
            $this->usages->assertDeletable('property-value', $id, $force, $context);
            $articles = $this->writer->articlesOfValue($id);
            $value = $models->find(Value::class, $id);
            if ($value !== null) {
                $models->remove($value);
                $models->flush();
            }
            $this->writer->deleteTranslations(['propertyvalue', self::ATTRIBUTE_TABLE], [$id]);
            $this->writer->indexArticles($articles);
            $this->writer->indexValue($id, $stored['groupId'], ORMBacklogSubscriber::EVENT_PROPERTY_OPTION_DELETED);

            return $articles;
        });
        $this->writer->refreshAll($articles !== []);

        return ResponseFactory::noContent();
    }

    /**
     * Saves; another request that added the same text at the same moment leads to the same answer as the check before.
     *
     * @param Closure(ModelManager): int $work
     */
    private function write(Closure $work): int
    {
        try {
            return $this->writer->transaction($work);
        } catch (UniqueConstraintViolationException) {
            throw ProblemException::invalidFields([['field' => 'value', 'code' => 'taken']]);
        }
    }

    /**
     * @param StoredValue|null     $stored null for a new value
     * @param array<string, mixed> $body
     */
    private function save(ModelManager $models, ?array $stored, array $body, AdminApiContext $context): int
    {
        $input = PropertyInput::value($body, $stored);
        $errors = $input['errors'];
        $invalid = array_column($errors, 'field');
        $groupId = (int) $input['groupId'];
        $group = $groupId > 0 ? $models->find(Option::class, $groupId) : null;
        if ($group === null && !\in_array('groupId', $invalid, true)) {
            $errors[] = ['field' => 'groupId', 'code' => 'not_found'];
        }
        // Compared by the database, as its unique key does: upper and lower case and accents make no difference
        if ($group !== null && !\in_array('value', $invalid, true)
            && $this->connection->fetchOne('SELECT 1 FROM s_filter_values WHERE optionID = ? AND value = ? AND id <> ?', [$groupId, $input['value'], $stored['id'] ?? 0]) !== false
        ) {
            $errors[] = ['field' => 'value', 'code' => 'taken'];
        }
        $mediaError = $this->recordChecker->check(['type' => ConfigFieldMapper::TYPE_MEDIA] + ConfigFieldMapper::media('image', 'id', false), $input['mediaId'], $stored['mediaId'] ?? null, $context);
        if ($mediaError !== null) {
            $errors[] = ['field' => 'mediaId', 'code' => $mediaError];
        }
        $attributes = $this->attributeForm->validate($this->fields($context), $body['attributes'] ?? [], 'attributes.', self::ATTRIBUTE_TABLE, $stored['id'] ?? null, $context);
        $errors = [...$errors, ...$attributes['errors']];
        if ($errors !== [] || $group === null) {
            throw ProblemException::invalidFields($errors);
        }

        if ($stored === null) {
            $value = new Value($group, $input['value']);
            // New values go to the end
            $value->setPosition((int) $this->connection->fetchOne('SELECT LEAST(COALESCE(MAX(position) + 1, 0), ' . PropertyInput::MAX_POSITION . ') FROM s_filter_values WHERE optionID = ?', [$groupId]));
        } else {
            $value = $models->find(Value::class, $stored['id']) ?? throw ProblemException::notFound('Unknown value.');
            $value->setValue($input['value']);
        }
        $value->setNumericValue($input['manualNumber']);
        if ($input['mediaId'] !== ($stored['mediaId'] ?? null)) {
            $value->setMedia($input['mediaId'] !== null ? $models->find(Media::class, $input['mediaId']) : null);
        }
        $models->persist($value);
        $models->flush();
        $id = (int) $value->getId();
        if ($stored === null || $attributes['values'] !== []) {
            $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $attributes['values']);
        }
        $this->writer->indexValue($id, $groupId, $stored === null ? ORMBacklogSubscriber::EVENT_PROPERTY_OPTION_INSERTED : ORMBacklogSubscriber::EVENT_PROPERTY_OPTION_UPDATED);

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT v.id, v.optionID, v.value, v.position, v.media_id, v.numeric_value, o.name AS group_name, ' . self::ARTICLE_COUNT . ' AS article_count
             FROM s_filter_values v INNER JOIN s_filter_options o ON o.id = v.optionID WHERE v.id = ?',
            [$id]
        );
        if ($rows === []) {
            throw ProblemException::notFound('Unknown value.');
        }
        $stored = self::record($rows[0]);

        return $this->present($rows)[0] + [
            'attributes' => (object) $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $this->fields($context)),
            'changed' => $this->changed($stored, $context),
        ];
    }

    /**
     * Rows of the API; "place" is the place in the order of the property, counted from 1; "mediaName", "mediaPath" and "previewPath" are null without an image or if it no longer exists.
     * "number" is the number for the slider: the one entered by hand or the one of the text; without one, "numberReason"
     * tells why and "numberSuggestion" is a number to confirm.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function present(array $rows): array
    {
        $records = array_map(self::record(...), $rows);
        $media = $this->media->byIds(array_values(array_unique(array_filter(array_column($records, 'mediaId')))));
        $groupIds = array_values(array_unique(array_column($records, 'groupId')));
        $places = $this->places($groupIds);
        $numbers = $this->sliders->numbersOfGroups($groupIds);

        return array_map(static function (array $record, array $row) use ($media, $places, $numbers): array {
            $medium = $record['mediaId'] !== null ? ($media[$record['mediaId']] ?? null) : null;

            return $record + [
                'group' => (string) $row['group_name'],
                'place' => $places[$record['id']] ?? 1,
                'articleCount' => (int) $row['article_count'],
                'number' => $numbers[$record['id']]['number'] ?? null,
                'numberReason' => $numbers[$record['id']]['reason'] ?? null,
                'numberSuggestion' => $numbers[$record['id']]['suggestion'] ?? null,
                'mediaName' => $medium['name'] ?? null,
                'mediaPath' => $medium['path'] ?? null,
                'previewPath' => $medium['previewPath'] ?? null,
            ];
        }, $records, $rows);
    }

    /**
     * Places of all values of the properties. Not the stored position: the Ext JS module creates every value at 0, and
     * deleted values leave gaps.
     *
     * @param list<int> $groupIds
     *
     * @return array<int, int> value id => place, counted from 1
     */
    private function places(array $groupIds): array
    {
        $places = [];
        $counts = [];
        $rows = $groupIds !== [] ? $this->connection->executeQuery(
            'SELECT id, optionID FROM s_filter_values WHERE optionID IN (?) ORDER BY optionID, position, id',
            [$groupIds],
            [ArrayParameterType::INTEGER]
        )->iterateNumeric() : [];
        foreach ($rows as [$id, $groupId]) {
            $places[(int) $id] = $counts[(int) $groupId] = ($counts[(int) $groupId] ?? 0) + 1;
        }

        return $places;
    }

    /**
     * Without the position: it belongs to the order of the values, which is saved on its own.
     *
     * @param StoredValue $stored
     */
    private function changed(array $stored, AdminApiContext $context): string
    {
        unset($stored['position']);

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
     * @return StoredValue
     */
    private function row(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, optionID, value, position, media_id, numeric_value FROM s_filter_values WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown value.');
        }

        return self::record($row);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return StoredValue
     */
    private static function record(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'groupId' => (int) $row['optionID'],
            'value' => (string) $row['value'],
            'position' => (int) $row['position'],
            'mediaId' => $row['media_id'] !== null ? (int) $row['media_id'] : null,
            'manualNumber' => $row['numeric_value'] !== null ? (float) $row['numeric_value'] : null,
        ];
    }
}
