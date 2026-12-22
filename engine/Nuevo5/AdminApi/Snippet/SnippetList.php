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

namespace Nuevo5\AdminApi\Snippet;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;

/**
 * Texts of one set as the shop shows them: own text, otherwise the one of the next set of the chain
 * ({@see SnippetSets::chain()}). The search finds the text shown, wherever it comes from.
 *
 * @phpstan-import-type SetKey from SnippetSets
 */
final class SnippetList
{
    public static function definition(int $sets = 1): ListDefinition
    {
        $text = self::text(0, $sets);

        return new ListDefinition([
            new ListColumn('id', 'k.id', ListColumn::TYPE_INTEGER),
            new ListColumn('text', $text, sortable: false, searchable: true),
            new ListColumn('namespace', 'k.namespace', searchable: true),
            new ListColumn('name', 'k.name', searchable: true),
            new ListColumn('empty', '(COALESCE(' . $text . ", '') = '')", ListColumn::TYPE_BOOLEAN),
            new ListColumn('translated', "(COALESCE(v0.value, '') <> '')", ListColumn::TYPE_BOOLEAN),
            new ListColumn('customized', '(COALESCE(v0.dirty, 0) = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('updated', 'v0.updated', ListColumn::TYPE_DATETIME, slowSort: true),
        ], 'namespace,name', 'k.id');
    }

    /**
     * @param non-empty-list<SetKey> $chain
     */
    public static function builder(Connection $connection, array $chain, ?string $namespace): QueryBuilder
    {
        $builder = $connection->createQueryBuilder();
        $sets = [];
        foreach ($chain as $set) {
            $sets[] = '(s.shopID = ' . $set['shopId'] . ' AND s.localeID = ' . $set['localeId'] . ')';
        }
        $where = '(' . implode(' OR ', $sets) . ')';
        if ($namespace !== null) {
            $where .= ' AND ' . self::within('s.namespace', $builder->createNamedParameter($namespace), $builder->createNamedParameter(addcslashes($namespace, '\\%_') . '/%'));
        }
        $builder
            ->select('k.id', 'k.namespace', 'k.name', 'v0.value AS own', 'v0.dirty', 'v0.updated', (\count($chain) > 1 ? self::text(1, \count($chain)) : 'NULL') . ' AS inherited', self::source(\count($chain)) . ' AS source')
            ->from('(SELECT MIN(s.id) AS id, MIN(s.namespace) AS namespace, MIN(s.name) AS name FROM s_core_snippets s WHERE ' . $where . ' GROUP BY s.namespace, s.name)', 'k');
        foreach ($chain as $index => $set) {
            $alias = 'v' . $index;
            $builder->leftJoin('k', 's_core_snippets', $alias, sprintf('%1$s.namespace = k.namespace AND %1$s.shopID = %2$d AND %1$s.name = k.name AND %1$s.localeID = %3$d', $alias, $set['shopId'], $set['localeId']));
        }

        return $builder;
    }

    /**
     * Condition for a namespace and everything below it.
     */
    public static function within(string $column, string $exact, string $below): string
    {
        return '(' . $column . ' = ' . $exact . ' OR ' . $column . ' LIKE ' . $below . ')';
    }

    /**
     * @param array<string, mixed>   $row   of {@see self::builder()}
     * @param non-empty-list<SetKey> $chain
     *
     * @return array{id: int, namespace: string, name: string, text: string|null, own: string|null, inherited: string|null, empty: bool, translated: bool, customized: bool, source: SetKey|null, updated: string|null, changed: string}
     */
    public static function present(array $row, array $chain): array
    {
        $own = $row['own'] !== null ? (string) $row['own'] : null;
        $inherited = $row['inherited'] !== null ? (string) $row['inherited'] : null;
        $text = $own ?? $inherited;
        $updated = \is_string($row['updated'] ?? null) ? date_create_immutable($row['updated']) : false;

        return [
            'id' => (int) $row['id'],
            'namespace' => (string) $row['namespace'],
            'name' => (string) $row['name'],
            'text' => $text,
            'own' => $own,
            'inherited' => $inherited,
            'empty' => (string) $text === '',
            'translated' => (string) $own !== '',
            'customized' => (bool) $row['dirty'],
            'source' => $row['source'] !== null ? $chain[(int) $row['source']] : null,
            'updated' => $updated !== false ? $updated->format(\DATE_ATOM) : null,
            'changed' => SnippetWriter::fingerprint($own),
        ];
    }

    private static function text(int $from, int $to): string
    {
        $values = [];
        for ($index = $from; $index < $to; ++$index) {
            $values[] = 'v' . $index . '.value';
        }

        return \count($values) === 1 ? $values[0] : 'COALESCE(' . implode(', ', $values) . ')';
    }

    private static function source(int $sets): string
    {
        $cases = '';
        for ($index = 0; $index < $sets; ++$index) {
            $cases .= ' WHEN v' . $index . '.id IS NOT NULL THEN ' . $index;
        }

        return 'CASE' . $cases . ' END';
    }
}
