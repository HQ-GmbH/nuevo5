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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Configurator options in the article import and export (column "configurator", decision of the project lead
 * 2026-12-20, second stage): "Farbe: Rot|Größe: XL", one option per group, "|" between the groups and ":" between
 * group and option. Names of groups and options are compared without regard to case, as the Variant resource does;
 * the shop keeps its own spelling.
 */
final class ImportConfigurator
{
    public const MAX_GROUPS = 20;

    public const MAX_LENGTH = 255;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Options of a cell, or an error code: "configurator" (format: a part without ":", an empty name, a group twice,
     * more than {@see self::MAX_GROUPS} groups), "length" (a name longer than {@see self::MAX_LENGTH} characters).
     *
     * @return array{options: list<array{group: string, option: string}>}|array{error: string}
     */
    public static function parse(string $text): array
    {
        $options = [];
        $seen = [];
        foreach (explode('|', $text) as $part) {
            $separator = strpos($part, ':');
            if ($separator === false) {
                return ['error' => 'configurator'];
            }
            $group = trim(substr($part, 0, $separator));
            $option = trim(substr($part, $separator + 1));
            if ($group === '' || $option === '' || isset($seen[mb_strtolower($group)])) {
                return ['error' => 'configurator'];
            }
            if (mb_strlen($group) > self::MAX_LENGTH || mb_strlen($option) > self::MAX_LENGTH) {
                return ['error' => 'length'];
            }
            $seen[mb_strtolower($group)] = true;
            $options[] = ['group' => $group, 'option' => $option];
        }

        return \count($options) > self::MAX_GROUPS ? ['error' => 'configurator'] : ['options' => $options];
    }

    /**
     * Text of a cell: "Farbe: Rot|Größe: XL".
     *
     * @param list<array{group: string, option: string}> $options
     */
    public static function format(array $options): ?string
    {
        if ($options === []) {
            return null;
        }

        return implode('|', array_map(static fn (array $option): string => $option['group'] . ': ' . $option['option'], $options));
    }

    /**
     * Key of a combination, independent of order and case.
     *
     * @param list<array{group: string, option: string}> $options
     */
    public static function key(array $options): string
    {
        $parts = array_map(static fn (array $option): string => mb_strtolower($option['group']) . ':' . mb_strtolower($option['option']), $options);
        sort($parts);

        return implode('|', $parts);
    }

    /**
     * Group names of a combination in lower case, sorted.
     *
     * @param list<array{group: string, option: string}> $options
     *
     * @return list<string>
     */
    public static function groupKeys(array $options): array
    {
        $groups = array_map(static fn (array $option): string => mb_strtolower($option['group']), $options);
        sort($groups);

        return $groups;
    }

    /**
     * Options of variants, in the order of the groups.
     *
     * @param list<int> $variantIds
     *
     * @return array<int, list<array{group: string, option: string}>> variant id => options
     */
    public function variantOptions(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT r.article_id, o.name AS option_name, g.name AS group_name
             FROM s_article_configurator_option_relations r
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
             WHERE r.article_id IN (?)
             ORDER BY r.article_id, g.position, g.id',
            [$variantIds],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $result[(int) $row['article_id']][] = ['group' => (string) $row['group_name'], 'option' => (string) $row['option_name']];
        }

        return $result;
    }

    /**
     * The configurator of an article: its set, whether other articles use the set, the groups of the set with the
     * options of these groups (all options of the shop, as a variant may use a new one), and the combinations of
     * its variants.
     *
     * @return array{setId: int, shared: bool, groups: array<string, array{id: int, name: string, options: array<string, array{id: int, name: string}>}>, combinations: array<string, true>}
     */
    public function article(int $articleId): array
    {
        $setId = (int) $this->connection->fetchOne('SELECT configurator_set_id FROM s_articles WHERE id = ?', [$articleId]);
        $result = ['setId' => $setId, 'shared' => false, 'groups' => [], 'combinations' => []];
        if ($setId <= 0) {
            return $result;
        }
        $result['shared'] = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles WHERE configurator_set_id = ?', [$setId]) > 1;
        $groupIds = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT g.id, g.name FROM s_article_configurator_set_group_relations r
             INNER JOIN s_article_configurator_groups g ON g.id = r.group_id
             WHERE r.set_id = ? ORDER BY g.position, g.id',
            [$setId]
        ) as $row) {
            $result['groups'][mb_strtolower((string) $row['name'])] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'options' => []];
            $groupIds[(int) $row['id']] = mb_strtolower((string) $row['name']);
        }
        if ($groupIds !== []) {
            $options = [];
            foreach ($this->connection->fetchAllAssociative(
                'SELECT id, group_id, name FROM s_article_configurator_options WHERE group_id IN (?) ORDER BY position, id',
                [array_keys($groupIds)],
                [ArrayParameterType::INTEGER]
            ) as $row) {
                $options[$groupIds[(int) $row['group_id']]][mb_strtolower((string) $row['name'])] ??= ['id' => (int) $row['id'], 'name' => (string) $row['name']];
            }
            foreach ($result['groups'] as $key => $group) {
                $result['groups'][$key] = ['options' => $options[$key] ?? []] + $group;
            }
        }
        $variantIds = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_articles_details WHERE articleID = ?', [$articleId]));
        foreach ($this->variantOptions($variantIds) as $options) {
            $result['combinations'][self::key($options)] = true;
        }

        return $result;
    }

    /**
     * Groups and options of the shop for a new configurator: the spelling and ids of those that exist (null for new
     * ones).
     *
     * @param list<array{group: string, option: string}> $options
     *
     * @return list<array{groupId: int|null, group: string, optionId: int|null, option: string}>
     */
    public function resolve(array $options): array
    {
        $resolved = [];
        foreach ($options as $option) {
            $group = $this->connection->fetchAssociative('SELECT id, name FROM s_article_configurator_groups WHERE name = ? ORDER BY id LIMIT 1', [$option['group']]);
            if ($group === false) {
                $resolved[] = ['groupId' => null, 'group' => $option['group'], 'optionId' => null, 'option' => $option['option']];
                continue;
            }
            $known = $this->connection->fetchAssociative('SELECT id, name FROM s_article_configurator_options WHERE group_id = ? AND name = ? ORDER BY id LIMIT 1', [(int) $group['id'], $option['option']]);
            $resolved[] = [
                'groupId' => (int) $group['id'],
                'group' => (string) $group['name'],
                'optionId' => $known !== false ? (int) $known['id'] : null,
                'option' => $known !== false ? (string) $known['name'] : $option['option'],
            ];
        }

        return $resolved;
    }

    /**
     * Adds the options of a variant to the set of its article, so that a new option appears in the configurator of
     * the article page (the Variant resource creates the option, but does not add it to the set).
     */
    public function addToSet(int $articleId, int $variantId): void
    {
        $this->connection->executeStatement(
            'INSERT IGNORE INTO s_article_configurator_set_option_relations (set_id, option_id)
             SELECT a.configurator_set_id, r.option_id FROM s_articles a
             INNER JOIN s_article_configurator_option_relations r ON r.article_id = ?
             WHERE a.id = ? AND a.configurator_set_id IS NOT NULL',
            [$variantId, $articleId]
        );
    }
}
