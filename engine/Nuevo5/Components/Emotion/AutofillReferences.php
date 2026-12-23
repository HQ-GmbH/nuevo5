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

namespace Nuevo5\Components\Emotion;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Streams, categories and sortings that the settings of an automatically filled shopping world name.
 */
class AutofillReferences
{
    /**
     * The order chosen by hand belongs to one category and is no order for a selection.
     */
    private const SORTING = "SELECT sortings FROM s_search_custom_sorting WHERE sortings NOT LIKE '%ManualSorting%'";

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Checks input that passed AutofillConfig::validate().
     *
     * @return list<array{field: string, code: string}>
     */
    public function errors(AutofillConfig $config, string $field = 'autofill'): array
    {
        $errors = [];
        $random = false;
        foreach ($config->sources as $index => $source) {
            $name = $field . '.sources.' . $index;
            if ($source['type'] === 'stream') {
                if (!$this->streamExists($source['streamId'])) {
                    $errors[] = ['field' => $name . '.streamId', 'code' => 'not_found'];
                }
                $random = $random || $this->isRandomStream($source['streamId']);
                continue;
            }
            if ($source['categoryId'] !== null && $this->existingCategories([$source['categoryId']]) === []) {
                $errors[] = ['field' => $name . '.categoryId', 'code' => 'not_found'];
            }
            $sorting = $this->sorting($source['sortingId']);
            if ($source['sortingId'] !== null && $sorting === null) {
                $errors[] = ['field' => $name . '.sortingId', 'code' => 'option'];
            }
            $random = $random || str_contains((string) $sorting, 'RandomSorting');
        }
        if ($random && $config->loadMore) {
            $errors[] = ['field' => $field . '.loadMore', 'code' => 'invalid'];
        }

        return $errors;
    }

    public function streamExists(int $streamId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_product_streams WHERE id = ?', [$streamId]) !== false;
    }

    /**
     * @param list<int> $categoryIds
     *
     * @return list<int>
     */
    public function existingCategories(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        return array_values(array_map('\intval', $this->connection->createQueryBuilder()
            ->select('id')
            ->from('s_categories')
            ->where('id IN (:ids)')
            ->orderBy('id')
            ->setParameter('ids', $categoryIds, ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchFirstColumn()));
    }

    /**
     * Stored sorting as JSON; without an ID the first active one. Null if there is none.
     */
    public function sorting(?int $sortingId): ?string
    {
        $sorting = $sortingId === null
            ? $this->connection->fetchOne(self::SORTING . ' AND active = 1 ORDER BY position, id LIMIT 1')
            : $this->connection->fetchOne(self::SORTING . ' AND id = ?', [$sortingId]);

        return \is_string($sorting) ? $sorting : null;
    }

    private function isRandomStream(int $streamId): bool
    {
        return $this->connection->fetchOne(
            "SELECT 1 FROM s_product_streams streams
             LEFT JOIN s_search_custom_sorting customSorting ON customSorting.id = streams.sorting_id
             WHERE streams.id = ? AND COALESCE(NULLIF(customSorting.sortings, ''), streams.sorting) LIKE '%RandomSorting%'",
            [$streamId]
        ) !== false;
    }
}
