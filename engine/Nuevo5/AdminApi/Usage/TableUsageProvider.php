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

namespace Nuevo5\AdminApi\Usage;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Usages of the records of a table by joins.
 */
final class TableUsageProvider implements UsageProvider
{
    /**
     * @param string          $table table of the used records
     * @param list<UsageRule> $rules
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $recordType,
        private readonly string $table,
        private readonly array $rules,
    ) {
    }

    public function recordType(): string
    {
        return $this->recordType;
    }

    public function usages(array $ids): array
    {
        $usages = [];
        foreach ($this->rules as $rule) {
            $from = ' FROM ' . $this->table . ' r ' . $rule->join . ' WHERE ';
            $counts = $this->connection->fetchAllAssociative(
                'SELECT r.id AS record, COUNT(DISTINCT ' . $rule->id . ') AS amount' . $from . 'r.id IN (:ids) GROUP BY r.id',
                ['ids' => $ids],
                ['ids' => ArrayParameterType::INTEGER]
            );
            foreach ($counts as $row) {
                $id = (int) $row['record'];
                if ((int) $row['amount'] === 0) {
                    continue;
                }
                $examples = $this->connection->fetchFirstColumn(
                    'SELECT DISTINCT ' . $rule->id . ' AS example' . $from . 'r.id = ? AND ' . $rule->id . ' IS NOT NULL ORDER BY example LIMIT ' . Usage::MAX_EXAMPLES,
                    [$id]
                );
                $usages[$id][] = new Usage($rule->type, (int) $row['amount'], $rule->effect, array_map(intval(...), $examples), null, $rule->suggestion);
            }
        }

        return $usages;
    }
}
