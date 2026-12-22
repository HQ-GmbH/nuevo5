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

namespace Nuevo5\AdminApi\GlobalSearch;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Articles by the start of the number of a variant (unique index) and by words in the name (index of the names).
 */
final class ArticleSearch implements SearchProvider
{
    private const FIELDS = 'a.id, d.ordernumber, a.name, d.additionaltext, d.instock, a.active';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'articles';
    }

    public function rights(): array
    {
        return [['article', 'read']];
    }

    /**
     * @return list<array{id: int, number: string, name: string, inStock: int, active: bool}>
     */
    public function search(string $term, int $limit, AdminApiContext $context, string $language): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::FIELDS . ' FROM s_articles_details d INNER JOIN s_articles a ON a.id = d.articleID
             WHERE d.ordernumber LIKE ? ORDER BY d.ordernumber LIMIT ' . $limit,
            [SearchText::prefix($term)]
        );
        if (\count($rows) < $limit) {
            $words = \array_slice(preg_split('/\s+/u', $term, -1, \PREG_SPLIT_NO_EMPTY) ?: [], 0, 5);
            array_push($rows, ...$this->connection->fetchAllAssociative(
                'SELECT ' . self::FIELDS . ' FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id
                 WHERE ' . implode(' AND ', array_fill(0, \count($words), 'a.name LIKE ?')) . '
                 ORDER BY (a.name LIKE ?) DESC, a.active DESC, a.name, a.id LIMIT ' . $limit,
                [...array_map(SearchText::contains(...), $words), SearchText::prefix($term)]
            ));
        }

        $hits = [];
        foreach ($rows as $row) {
            // One hit per variant found by its number; an article found by its name only if none of them is listed
            $key = (string) $row['ordernumber'];
            $hits[$key] ??= [
                'id' => (int) $row['id'],
                'number' => $key,
                'name' => trim($row['name'] . ' ' . $row['additionaltext']),
                'inStock' => (int) $row['instock'],
                'active' => (int) $row['active'] === 1,
            ];
        }

        return \array_slice(array_values($hits), 0, $limit);
    }
}
