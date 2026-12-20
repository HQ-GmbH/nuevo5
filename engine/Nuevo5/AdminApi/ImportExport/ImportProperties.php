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

namespace Nuevo5\AdminApi\ImportExport;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use LogicException;
use Nuevo5\AdminApi\Article\ArticleTabWriter;
use Nuevo5\AdminApi\Form\ArticlePropertyInput;
use Shopware\Components\Api\Resource\Article as ArticleResource;

/**
 * Properties in the article import and export (second stage, decided 2026-12-20): column "propertyGroup" (name of
 * the property group, s_filter) and "properties" ("Farbe: Rot|Farbe: Blau|Material: Baumwolle", one value per part,
 * a property with several values repeats its name). Saved like the card "Eigenschaften" of the article page
 * (C3c7): through the article resource ("filterGroupId", "propertyValues"), which takes the existing value of a
 * property with the same text or creates it, and adds a property that the group does not have yet. Names of
 * properties are compared without regard to case; the shop keeps its own spelling.
 *
 * The property group must exist (property management); "properties" replaces all values of the article.
 */
final class ImportProperties
{
    public const MAX_VALUES = ArticlePropertyInput::MAX_VALUES;

    /**
     * @param (Closure(): ArticleResource)|null $articles only needed for saving
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ?Closure $articles = null,
    ) {
    }

    /**
     * Values of a cell, or the error code "properties" (a part without ":", an empty name or value, more than
     * {@see self::MAX_VALUES} values) or "length".
     *
     * @return array{values: list<array{option: string, value: string}>}|array{error: string}
     */
    public static function parse(string $text): array
    {
        $values = [];
        $seen = [];
        foreach (explode('|', $text) as $part) {
            $separator = strpos($part, ':');
            if ($separator === false) {
                return ['error' => 'properties'];
            }
            $option = trim(substr($part, 0, $separator));
            $value = trim(substr($part, $separator + 1));
            if ($option === '' || $value === '') {
                return ['error' => 'properties'];
            }
            if (mb_strlen($option) > ArticlePropertyInput::VALUE_LENGTH || mb_strlen($value) > ArticlePropertyInput::VALUE_LENGTH) {
                return ['error' => 'length'];
            }
            // The same value twice is one value
            $key = mb_strtolower($option) . ':' . mb_strtolower($value);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $values[] = ['option' => $option, 'value' => $value];
            }
        }

        return \count($values) > self::MAX_VALUES ? ['error' => 'properties'] : ['values' => $values];
    }

    /**
     * @param list<array{option: string, value: string}> $values
     */
    public static function format(array $values): ?string
    {
        if ($values === []) {
            return null;
        }

        return implode('|', array_map(static fn (array $value): string => $value['option'] . ': ' . $value['value'], $values));
    }

    /**
     * Key of a list of values, independent of order and case.
     *
     * @param list<array{option: string, value: string}> $values
     */
    public static function key(array $values): string
    {
        $parts = array_map(static fn (array $value): string => mb_strtolower($value['option']) . ':' . mb_strtolower($value['value']), $values);
        sort($parts);

        return implode('|', array_unique($parts));
    }

    /**
     * Group and values of articles, values in the order of the properties of the group.
     *
     * @param list<int> $articleIds
     *
     * @return array<int, array{groupId: int|null, group: string|null, values: list<array{id: int, option: string, value: string}>}>
     */
    public function current(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT a.id, f.id AS group_id, f.name FROM s_articles a LEFT JOIN s_filter f ON f.id = a.filtergroupID WHERE a.id IN (?)',
            [$articleIds],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $result[(int) $row['id']] = ['groupId' => $row['group_id'] !== null ? (int) $row['group_id'] : null, 'group' => $row['name'] !== null ? (string) $row['name'] : null, 'values' => []];
        }
        foreach ($this->connection->fetchAllAssociative(
            'SELECT fa.articleID, v.id, v.value, o.name AS option_name FROM s_filter_articles fa
             INNER JOIN s_articles a ON a.id = fa.articleID
             INNER JOIN s_filter_values v ON v.id = fa.valueID
             INNER JOIN s_filter_options o ON o.id = v.optionID
             LEFT JOIN s_filter_relations r ON r.optionID = o.id AND r.groupID = a.filtergroupID
             WHERE fa.articleID IN (?)
             ORDER BY fa.articleID, r.position IS NULL, r.position, o.id, v.position, v.value',
            [$articleIds],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            if (isset($result[(int) $row['articleID']])) {
                $result[(int) $row['articleID']]['values'][] = ['id' => (int) $row['id'], 'option' => (string) $row['option_name'], 'value' => (string) $row['value']];
            }
        }

        return $result;
    }

    /**
     * What a row changes: parameters of the article resource (null: nothing), the backup of the values before
     * (existing articles), the change for the test run, errors. $groupName null keeps the group; $values null keeps
     * the values, an empty list removes them.
     *
     * @param list<array{option: string, value: string}>|null $values
     *
     * @return array{params: array<string, mixed>|null, backup: array{groupId: int|null, valueIds: list<int>}|null, change: array<string, mixed>|null, errors: list<array{field: string, code: string}>}
     */
    public function plan(?int $articleId, ?string $groupName, ?array $values): array
    {
        $result = ['params' => null, 'backup' => null, 'change' => null, 'errors' => []];
        if ($groupName === null && $values === null) {
            return $result;
        }
        $current = $articleId !== null ? ($this->current([$articleId])[$articleId] ?? null) : null;
        $groupId = $current['groupId'] ?? null;
        $group = $current['group'] ?? null;
        if ($groupName !== null) {
            $found = $this->connection->fetchAssociative('SELECT id, name FROM s_filter WHERE name = ? ORDER BY id LIMIT 1', [$groupName]);
            if ($found === false) {
                $result['errors'][] = ['field' => 'propertyGroup', 'code' => 'property_group_unknown'];

                return $result;
            }
            $groupId = (int) $found['id'];
            $group = (string) $found['name'];
        }
        if ($values !== null && $values !== [] && $groupId === null) {
            $result['errors'][] = ['field' => 'propertyGroup', 'code' => 'required'];

            return $result;
        }

        $before = $current !== null ? array_map(static fn (array $value): array => ['option' => $value['option'], 'value' => $value['value']], $current['values']) : [];
        $groupChanged = $groupId !== ($current['groupId'] ?? null);
        $valuesChanged = $values !== null && self::key($values) !== self::key($before);
        if (!$groupChanged && !$valuesChanged) {
            return $result;
        }

        $params = [];
        if ($groupChanged) {
            $params['filterGroupId'] = $groupId ?? 0;
        }
        if ($values !== null) {
            $params['propertyValues'] = [];
            // Properties of the group by name; a new name becomes a new property of the group
            $options = [];
            foreach ($this->connection->fetchAllAssociative(
                'SELECT o.id, o.name FROM s_filter_relations r INNER JOIN s_filter_options o ON o.id = r.optionID WHERE r.groupID = ?',
                [(int) $groupId]
            ) as $row) {
                $options[mb_strtolower((string) $row['name'])] ??= (int) $row['id'];
            }
            foreach ($values as $value) {
                $optionId = $options[mb_strtolower($value['option'])] ?? null;
                $params['propertyValues'][] = ['value' => $value['value'], 'option' => $optionId !== null ? ['id' => $optionId] : ['name' => $value['option']]];
            }
        }
        $result['params'] = $params;
        if ($current !== null) {
            $result['backup'] = ['groupId' => $current['groupId'], 'valueIds' => array_column($current['values'], 'id')];
        }
        $result['change'] = [
            'field' => 'properties',
            'before' => trim(($current['group'] ?? '') . ' ' . (self::format($before) ?? '')),
            'after' => trim(($group ?? '') . ' ' . (self::format($values ?? $before) ?? '')),
        ];

        return $result;
    }

    /**
     * Saves the parameters of {@see self::plan()} for an existing article.
     *
     * @param array<string, mixed> $params
     */
    public function save(int $articleId, array $params): void
    {
        if ($this->articles === null) {
            throw new LogicException('The article resource is needed for saving properties.');
        }
        ArticleTabWriter::update(($this->articles)(), $articleId, $params);
    }

    /**
     * Writes a backup back: the group and the values that still exist.
     *
     * @param array<mixed> $backup
     */
    public function restore(int $articleId, array $backup): void
    {
        $groupId = \is_int($backup['groupId'] ?? null) && $this->connection->fetchOne('SELECT id FROM s_filter WHERE id = ?', [$backup['groupId']]) !== false ? $backup['groupId'] : null;
        $ids = array_values(array_filter(\is_array($backup['valueIds'] ?? null) ? $backup['valueIds'] : [], 'is_int'));
        $existing = $ids !== [] ? array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_filter_values WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER])) : [];
        $params = ['filterGroupId' => $groupId ?? 0, 'propertyValues' => $groupId !== null ? array_map(static fn (int $id): array => ['id' => $id], $existing) : []];
        $this->save($articleId, $params);
    }
}
