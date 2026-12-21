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
use Nuevo5\AdminApi\Article\ArticleTabWriter;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticlePropertyInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Symfony\Component\HttpFoundation\Request;

/**
 * Properties of an article (step C3c7, docs/BACKEND-ARCHITEKTUR.md), as the tab "Eigenschaften" of the Ext JS article
 * module (Shopware_Controllers_Backend_Article::getPropertyListAction, getPropertyValuesAction,
 * createPropertyValueAction, setPropertyListAction): choose the property group, assign values per property, create
 * new values.
 *
 * Saving goes through the article resource of the REST API ("filterGroupId", "propertyValues"), which also creates new
 * values, instead of the Doctrine collection of the Ext JS controller. New values are created on saving, not
 * immediately as in the Ext JS module, so that an unsaved form leaves no values behind.
 *
 * Privileges as in the Ext JS module: "article" / "read" to read, "save" to change.
 */
final class ArticlePropertyController
{
    public const MAX_LIMIT = 200;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ArticleTabWriter $writer,
    ) {
    }

    /**
     * Property groups with their properties, in the order of the core: groups by position, properties by the
     * position of the relation.
     *
     * @return array{groups: list<array{id: int, name: string, sortMode: int, options: list<array{id: int, name: string, filterable: bool}>}>}
     */
    #[AdminRoute(path: '/articles/property-groups', methods: ['GET'], name: 'articles.property_groups', acl: 'article:read')]
    public function groups(Request $request, AdminApiContext $context): array
    {
        $options = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT r.groupID, o.id, o.name, o.filterable FROM s_filter_relations r
             INNER JOIN s_filter_options o ON o.id = r.optionID
             ORDER BY r.groupID, r.position, o.name, o.id'
        ) as $row) {
            $options[(int) $row['groupID']][] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'filterable' => (int) $row['filterable'] === 1];
        }

        $groups = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, sortmode FROM s_filter ORDER BY position, name, id') as $row) {
            $groups[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'sortMode' => (int) $row['sortmode'],
                'options' => $options[(int) $row['id']] ?? [],
            ];
        }

        return ['groups' => $groups];
    }

    /**
     * Values of one property for the selection, sorted as in the shop (sort mode of the group "groupId"), filtered
     * by "q" (part of the value). At most "limit" values (default 50, at most 200).
     *
     * @return array{data: list<array{id: int, value: string}>, total: int}
     */
    #[AdminRoute(path: '/articles/property-values', methods: ['GET'], name: 'articles.property_values', acl: 'article:read', query: ['groupId', 'limit', 'optionId', 'q'])]
    public function values(Request $request, AdminApiContext $context): array
    {
        $optionId = ArticlePropertyInput::id($request->query->get('optionId'));
        if ($optionId === null) {
            throw ProblemException::badRequest('"optionId" must be a positive whole number.');
        }
        $groupId = $request->query->get('groupId');
        $sortMode = ArticlePropertyInput::SORT_ALPHANUMERIC;
        if ($groupId !== null) {
            $id = ArticlePropertyInput::id($groupId);
            if ($id === null) {
                throw ProblemException::badRequest('"groupId" must be a positive whole number.');
            }
            $mode = $this->connection->fetchOne('SELECT sortmode FROM s_filter WHERE id = ?', [$id]);
            $sortMode = $mode === false ? $sortMode : (int) $mode;
        }
        $limit = $request->query->get('limit', '50');
        if (!\is_string($limit) || preg_match('/^\d{1,3}$/', $limit) !== 1 || (int) $limit < 1 || (int) $limit > self::MAX_LIMIT) {
            throw ProblemException::badRequest('"limit" must be between 1 and ' . self::MAX_LIMIT . '.');
        }
        $query = $request->query->get('q', '');
        if (!\is_string($query) || mb_strlen($query) > 100) {
            throw ProblemException::badRequest('"q" must be text of at most 100 characters.');
        }

        $sql = 'SELECT id, value, position FROM s_filter_values WHERE optionID = ?';
        $params = [$optionId];
        if (trim($query) !== '') {
            $sql .= " AND value LIKE ? ESCAPE '\\\\'";
            $params[] = '%' . addcslashes(trim($query), '%_\\') . '%';
        }
        $rows = array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'value' => (string) $row['value'], 'position' => (int) $row['position']],
            $this->connection->fetchAllAssociative($sql, $params)
        );
        $rows = ArticlePropertyInput::sort($rows, $sortMode);

        return [
            'data' => array_map(static fn (array $row): array => ['id' => $row['id'], 'value' => $row['value']], \array_slice($rows, 0, (int) $limit)),
            'total' => \count($rows),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/properties', methods: ['GET'], name: 'articles.properties', acl: 'article:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Sets the property group and the values of an article. "values" replaces all values; without a group the
     * article has no values. "changed" as for PUT /articles/{id}.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/properties', methods: ['PUT'], name: 'articles.properties.update', acl: 'article:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = $this->writer->guard($id, JsonBody::decode($request))['body'];
        $checked = ArticlePropertyInput::check($body);
        $errors = $checked['errors'];
        $groupId = $checked['groupId'];

        if ($groupId !== null && $this->connection->fetchOne('SELECT id FROM s_filter WHERE id = ?', [$groupId]) === false) {
            $errors[] = ['field' => 'groupId', 'code' => 'not_found'];
        }
        $propertyValues = [];
        if ($groupId !== null && $errors === []) {
            $options = array_map('intval', $this->connection->fetchFirstColumn('SELECT optionID FROM s_filter_relations WHERE groupID = ?', [$groupId]));
            $ids = array_values(array_filter(array_column($checked['values'], 'id'), static fn (?int $value): bool => $value !== null));
            $known = [];
            if ($ids !== []) {
                foreach ($this->connection->fetchAllKeyValue(
                    'SELECT id, optionID FROM s_filter_values WHERE id IN (?)',
                    [$ids],
                    [ArrayParameterType::INTEGER]
                ) as $valueId => $optionId) {
                    $known[(int) $valueId] = (int) $optionId;
                }
            }
            foreach ($checked['values'] as $index => $value) {
                if (!\in_array($value['optionId'], $options, true)) {
                    $errors[] = ['field' => 'values.' . $index . '.optionId', 'code' => 'not_in_group'];
                } elseif ($value['id'] !== null && ($known[$value['id']] ?? null) !== $value['optionId']) {
                    $errors[] = ['field' => 'values.' . $index . '.id', 'code' => 'not_found'];
                } elseif ($value['id'] !== null) {
                    $propertyValues[] = ['id' => $value['id']];
                } else {
                    // The resource takes the existing value of the property with this text or creates it
                    $propertyValues[] = ['value' => $value['value'], 'option' => ['id' => $value['optionId']]];
                }
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $this->writer->transaction(static function (ArticleResource $resource) use ($id, $groupId, $propertyValues): void {
            // 0 removes the group; an empty list removes all values
            ArticleTabWriter::update($resource, $id, ['filterGroupId' => $groupId ?? 0, 'propertyValues' => $propertyValues]);
        });

        return $this->load($id, $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $article = $this->connection->fetchAssociative(
            'SELECT a.changetime, a.filtergroupID, f.sortmode FROM s_articles a LEFT JOIN s_filter f ON f.id = a.filtergroupID WHERE a.id = ?',
            [$id]
        );
        if ($article === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $groupId = (int) $article['filtergroupID'] > 0 && $article['sortmode'] !== null ? (int) $article['filtergroupID'] : null;

        // Properties in the order of the group, values per property as the shop sorts them
        $byOption = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT v.id, v.optionID, v.value, v.position FROM s_filter_articles fa
             INNER JOIN s_filter_values v ON v.id = fa.valueID
             LEFT JOIN s_filter_relations r ON r.optionID = v.optionID AND r.groupID = ?
             WHERE fa.articleID = ?
             ORDER BY r.position IS NULL, r.position, v.optionID',
            [(int) $article['filtergroupID'], $id]
        ) as $row) {
            $byOption[(int) $row['optionID']][] = ['id' => (int) $row['id'], 'value' => (string) $row['value'], 'position' => (int) $row['position']];
        }
        $values = [];
        foreach ($byOption as $optionId => $rows) {
            foreach (ArticlePropertyInput::sort($rows, $groupId !== null ? (int) $article['sortmode'] : ArticlePropertyInput::SORT_ALPHANUMERIC) as $row) {
                $values[] = ['id' => $row['id'], 'optionId' => $optionId, 'value' => $row['value']];
            }
        }

        return [
            'changed' => ArticleTabWriter::dateTime($article['changetime']),
            'groupId' => $groupId,
            'values' => $values,
            'canSave' => $context->isAllowed('article', 'save'),
        ];
    }
}
