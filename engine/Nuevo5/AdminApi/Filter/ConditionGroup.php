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

namespace Nuevo5\AdminApi\Filter;

/**
 * A group of conditions joined with AND ("all") or OR ("any"); groups can contain groups up to
 * {@see ConditionTree::MAX_DEPTH} levels. Created by {@see ConditionTree::parse()} only.
 */
final class ConditionGroup
{
    public const ALL = 'all';
    public const ANY = 'any';

    /**
     * @param list<Condition|ConditionGroup> $conditions
     */
    public function __construct(
        public readonly string $match,
        public readonly array $conditions,
    ) {
    }

    public function isEmpty(): bool
    {
        foreach ($this->conditions as $condition) {
            if ($condition instanceof Condition || !$condition->isEmpty()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Number of conditions in the group and all subgroups.
     */
    public function count(): int
    {
        $count = 0;
        foreach ($this->conditions as $condition) {
            $count += $condition instanceof Condition ? 1 : $condition->count();
        }

        return $count;
    }

    /**
     * Stored form (JSON), as a client sends it.
     *
     * @return array{match: string, conditions: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'match' => $this->match,
            'conditions' => array_map(static fn (Condition|ConditionGroup $condition): array => $condition->toArray(), $this->conditions),
        ];
    }

    /**
     * Values of all conditions on the field $name, e.g. the category ids of a stored filter.
     *
     * @return list<bool|int|float|string|null>
     */
    public function valuesOf(string $name): array
    {
        $values = [];
        foreach ($this->conditions as $condition) {
            if ($condition instanceof ConditionGroup) {
                array_push($values, ...$condition->valuesOf($name));
            } elseif ($condition->field->name === $name) {
                array_push($values, ...(\is_array($condition->value) ? $condition->value : [$condition->value]));
            }
        }

        return $values;
    }
}
