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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Generator;
use Nuevo5\AdminApi\ImportExport\TableFormula;
use Nuevo5\AdminApi\ImportExport\TableValues;

/**
 * Snippets as a table with a row per snippet and two columns per set, as the Ext JS backend writes and reads it:
 * namespace; name; value-de_DE-1; dirty-de_DE-1; … ("dirty": 1 for a text changed in the shop).
 *
 * @phpstan-import-type SetKey from SnippetSets
 * @phpstan-import-type SnippetSet from SnippetSets
 */
final class SnippetTable
{
    public const NAMESPACE = 'namespace';
    public const NAME = 'name';

    private const VALUE = '/^value-([a-z]{2,3}_[A-Z]{2})-([1-9]\d{0,8})$/D';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<SnippetSet> $sets
     *
     * @return list<string>
     */
    public static function header(array $sets): array
    {
        $header = [self::NAMESPACE, self::NAME];
        foreach ($sets as $set) {
            $header[] = 'value-' . $set['locale'] . '-' . $set['shopId'];
            $header[] = 'dirty-' . $set['locale'] . '-' . $set['shopId'];
        }

        return $header;
    }

    /**
     * Locale and shop of a column with texts, null for other columns.
     *
     * @return array{locale: string, shopId: int}|null
     */
    public static function column(string $header): ?array
    {
        return preg_match(self::VALUE, $header, $match) === 1 ? ['locale' => $match[1], 'shopId' => (int) $match[2]] : null;
    }

    /**
     * Text of a cell of an uploaded file, null for a formula.
     */
    public static function cell(mixed $cell): ?string
    {
        return match (true) {
            $cell instanceof TableFormula => null,
            \is_bool($cell) => $cell ? '1' : '0',
            \is_scalar($cell) => str_replace("\r\n", "\n", TableValues::unprotect((string) $cell)),
            default => '',
        };
    }

    /**
     * @param list<SnippetSet> $sets
     * @param bool             $customizedOnly only snippets with a text changed in the shop, in one of the sets
     *
     * @return Generator<int, list<string|int|null>>
     */
    public function rows(array $sets, ?string $namespace, bool $customizedOnly): Generator
    {
        $offsets = [];
        foreach ($sets as $index => $set) {
            $offsets[$set['shopId'] . '-' . $set['localeId']] = 2 + 2 * $index;
        }
        $empty = array_fill(0, 2 + 2 * \count($sets), null);
        $sql = 'SELECT s.namespace, s.name, s.shopID, s.localeID, s.value, s.dirty FROM s_core_snippets s WHERE s.shopID IN (:shops) AND s.localeID IN (:locales)';
        $parameters = ['shops' => array_column($sets, 'shopId'), 'locales' => array_column($sets, 'localeId')];
        if ($namespace !== null) {
            $sql .= ' AND ' . SnippetList::within('s.namespace', ':exact', ':below');
            $parameters += ['exact' => $namespace, 'below' => addcslashes($namespace, '\\%_') . '/%'];
        }
        $result = $this->connection->executeQuery($sql . ' ORDER BY s.namespace, s.name, s.shopID, s.localeID', $parameters, ['shops' => ArrayParameterType::INTEGER, 'locales' => ArrayParameterType::INTEGER]);

        $key = null;
        $line = $empty;
        $customized = false;
        foreach ($result->iterateAssociative() as $row) {
            $offset = $offsets[$row['shopID'] . '-' . $row['localeID']] ?? null;
            if ($offset === null) {
                continue;
            }
            $next = mb_strtolower($row['namespace'] . "\n" . $row['name']);
            if ($next !== $key) {
                if ($key !== null && ($customized || !$customizedOnly)) {
                    yield array_values($line);
                }
                $key = $next;
                $customized = false;
                $line = $empty;
                $line[0] = (string) $row['namespace'];
                $line[1] = (string) $row['name'];
            }
            $line[$offset] = (string) $row['value'];
            $line[$offset + 1] = (int) $row['dirty'];
            $customized = $customized || (int) $row['dirty'] === 1;
        }
        if ($key !== null && ($customized || !$customizedOnly)) {
            yield array_values($line);
        }
    }
}
