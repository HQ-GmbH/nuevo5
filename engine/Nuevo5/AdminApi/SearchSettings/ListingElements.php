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

namespace Nuevo5\AdminApi\SearchSettings;

use Doctrine\DBAL\Connection;
use LogicException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;
use Shopware\Components\CacheManager;
use Shopware\Components\Model\ModelManager;
use Throwable;

/**
 * What filters (s_search_custom_facet) and sortings (s_search_custom_sorting) have in common: rows, order, and the
 * lists of ids "|1|2|" with which categories and the search settings choose them.
 */
final class ListingElements
{
    public const FACET = 'facet';
    public const SORTING = 'sorting';

    /**
     * Kind => table, query for the rows, column of s_categories, basic setting of the search
     */
    private const KINDS = [
        self::FACET => ['s_search_custom_facet', 'SELECT id, name, active, display_in_categories, deletable, position, facet FROM s_search_custom_facet', 'facet_ids', 'searchFacets'],
        self::SORTING => ['s_search_custom_sorting', 'SELECT id, label, active, display_in_categories, position, sortings FROM s_search_custom_sorting', 'sorting_ids', 'searchSortings'],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly CacheManager $cacheManager,
        private readonly TranslationTypeRegistry $translationTypes,
        private readonly TranslationStore $translations,
        private readonly ?ChangeReports $changes = null,
    ) {
    }

    /**
     * All rows in their order. The lists are short and shown as a whole, because the order is set there.
     *
     * @param self::FACET|self::SORTING $kind
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $kind): array
    {
        return $this->connection->fetchAllAssociative(self::KINDS[$kind][1] . ' ORDER BY position, id');
    }

    /**
     * @param self::FACET|self::SORTING $kind
     *
     * @return array<string, mixed>
     */
    public function row(string $kind, int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative(self::KINDS[$kind][1] . ' WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);

        return $row !== false ? $row : throw ProblemException::notFound($kind === self::FACET ? 'This filter does not exist.' : 'This sorting does not exist.');
    }

    /**
     * Position behind the last one, for a new row.
     *
     * @param self::FACET|self::SORTING $kind
     */
    public function nextPosition(string $kind): int
    {
        return 1 + max(0, (int) $this->connection->fetchOne(sprintf('SELECT MAX(position) FROM %s', self::KINDS[$kind][0])));
    }

    /**
     * Saves the order of all rows. The ids must be exactly the existing ones, otherwise somebody added or deleted one
     * in the meantime (409).
     *
     * @param self::FACET|self::SORTING $kind
     */
    public function order(string $kind, mixed $ids): void
    {
        if (!\is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            throw ProblemException::invalidFields([['field' => 'ids', 'code' => $ids === null ? 'required' : 'type']]);
        }
        $table = self::KINDS[$kind][0];
        $this->transaction(function () use ($table, $ids): void {
            $existing = array_map('intval', $this->connection->fetchFirstColumn(sprintf('SELECT id FROM %s ORDER BY id FOR UPDATE', $table)));
            $sorted = $ids;
            sort($sorted);
            if ($sorted !== $existing) {
                throw new ProblemException(409, 'Conflict', 'The list was changed in the meantime.', extensions: ['code' => 'changed']);
            }
            foreach (array_map('intval', $ids) as $index => $id) {
                $this->connection->update($table, ['position' => $index + 1], ['id' => $id]);
            }
        });
    }

    /**
     * Moves one row and numbers all rows from 1 again, for the classic form.
     *
     * @param self::FACET|self::SORTING $kind
     * @param int                       $position without $target: the row goes behind all rows up to this position
     * @param int|null                  $target   row it was dropped on
     *
     * @return bool false if one of the rows does not exist
     */
    public function move(string $kind, int $id, int $position, ?int $target = null, bool $before = false): bool
    {
        return $this->transaction(function () use ($kind, $id, $position, $target, $before): bool {
            /** @var array<int, numeric-string> $positions */
            $positions = $this->connection->fetchAllKeyValue(sprintf('SELECT id, position FROM %s ORDER BY position, id FOR UPDATE', self::KINDS[$kind][0]));
            if (!isset($positions[$id]) || ($target !== null && !isset($positions[$target]))) {
                return false;
            }
            if ($target === $id) {
                return true;
            }
            unset($positions[$id]);
            $ids = array_keys($positions);
            $offset = $target !== null
                ? (int) array_search($target, $ids, true) + ($before ? 0 : 1)
                : \count(array_filter($positions, static fn (mixed $current): bool => (int) $current <= $position));
            array_splice($ids, $offset, 0, [$id]);
            $this->order($kind, $ids);

            return true;
        });
    }

    /**
     * Number of categories that chose each row themselves.
     *
     * @param self::FACET|self::SORTING $kind
     *
     * @return array<int, int> by id
     */
    public function categoryCounts(string $kind): array
    {
        $counts = [];
        foreach ($this->connection->fetchFirstColumn(sprintf("SELECT %1\$s FROM s_categories WHERE %1\$s LIKE '%%|%%'", self::KINDS[$kind][2])) as $list) {
            foreach (array_unique(self::ids((string) $list)) as $id) {
                $counts[$id] = ($counts[$id] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * Ids the search of at least one shop offers.
     *
     * @param self::FACET|self::SORTING $kind
     *
     * @return list<int>
     */
    public function inSearch(string $kind): array
    {
        $values = $this->settings($kind);
        // Without a value of the first shop the default applies
        if (!\in_array(1, array_column($values, 'shop'), true)) {
            $values[] = ['list' => (string) self::value($this->connection->fetchOne('SELECT value FROM s_core_config_elements WHERE name = ?', [self::KINDS[$kind][3]]))];
        }

        return array_values(array_unique(array_merge([], ...array_map(static fn (array $value): array => self::ids($value['list']), $values))));
    }

    /**
     * Takes a deleted row out of the lists of the categories and the search settings and removes its translations. A
     * category without any choice left shows the general filters or sortings again. Call it in the transaction that
     * deletes the row.
     *
     * @param self::FACET|self::SORTING $kind
     *
     * @return bool whether a basic setting changed; then call clearConfigCache() after the commit
     */
    public function release(string $kind, int $id): bool
    {
        [, , $column, $setting] = self::KINDS[$kind];
        $type = $this->translationTypes->get($kind) ?? throw new LogicException(sprintf('No translation type "%s".', $kind));
        $this->translations->remove($type, $id);
        foreach ($this->connection->fetchAllAssociative(sprintf('SELECT id, %1$s AS list FROM s_categories WHERE %1$s LIKE ? FOR UPDATE', $column), ['%|' . $id . '|%']) as $category) {
            $this->connection->update('s_categories', [$column => self::without((string) $category['list'], $id)], ['id' => (int) $category['id']]);
        }
        $changed = false;
        foreach ($this->settings($kind) as $value) {
            if (\in_array($id, self::ids($value['list']), true)) {
                $this->connection->update('s_core_config_values', ['value' => serialize((string) self::without($value['list'], $id))], ['id' => $value['id']]);
                $changed = true;
            }
        }
        $element = $this->connection->fetchAssociative('SELECT id, value FROM s_core_config_elements WHERE name = ?', [$setting]);
        $default = $element !== false ? (string) self::value($element['value']) : '';
        if ($element !== false && !\in_array(1, array_column($this->settings($kind), 'shop'), true) && \in_array($id, self::ids($default), true)) {
            // The first shop has no value of its own, so the default of the setting applies
            $this->connection->insert('s_core_config_values', ['element_id' => (int) $element['id'], 'shop_id' => 1, 'value' => serialize((string) self::without($default, $id))]);
            $changed = true;
        }

        if ($changed && $element !== false) {
            $this->changes?->updated(ChangedEntity::Setting, [(int) $element['id']], $setting);
        }

        return $changed;
    }

    public function clearConfigCache(): void
    {
        $this->cacheManager->clearConfigCache();
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        } finally {
            $this->models->clear();
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function model(string $class, int $id): object
    {
        return $this->models->find($class, $id) ?? throw new LogicException(sprintf('%s %d disappeared.', $class, $id));
    }

    public function save(object $model): void
    {
        $this->models->persist($model);
        $this->models->flush();
    }

    public function remove(object $model): void
    {
        $this->models->remove($model);
        $this->models->flush();
    }

    /**
     * @return list<int>
     */
    private static function ids(string $list): array
    {
        return array_map('intval', array_values(array_filter(explode('|', $list), 'is_numeric')));
    }

    /**
     * List "|1|2|" without an id, null if none is left.
     */
    private static function without(string $list, int $id): ?string
    {
        $ids = array_diff(self::ids($list), [$id]);

        return $ids === [] ? null : '|' . implode('|', $ids) . '|';
    }

    /**
     * Own values of the shops for the setting.
     *
     * @return list<array{id: int, shop: int, list: string}>
     */
    private function settings(string $kind): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT v.id, v.shop_id, v.value FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = ?',
            [self::KINDS[$kind][3]]
        );

        return array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'shop' => (int) $row['shop_id'], 'list' => (string) self::value($row['value'])], $rows);
    }

    private static function value(mixed $serialized): ?string
    {
        $value = \is_string($serialized) ? @unserialize($serialized, ['allowed_classes' => false]) : null;

        return \is_scalar($value) ? (string) $value : null;
    }
}
