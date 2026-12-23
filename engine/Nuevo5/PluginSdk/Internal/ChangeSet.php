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

namespace Nuevo5\PluginSdk\Internal;

use DateTimeImmutable;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeOriginInfo;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Event\StatusChange;

/**
 * Collected changes, one entry per record and origin. Several changes of a record become one.
 */
final class ChangeSet
{
    public const IDS_PER_CHANGE = 100;

    /**
     * With more records the names of the fields are dropped, so that an import does not fill the memory
     */
    public const MAX_DETAILED = 5000;

    /**
     * By entity and origin; "types" is null for a record that was created and deleted again. "fields" is missing for
     * records whose fields are not known.
     *
     * @var array<string, array{entity: ChangedEntity, origin: ChangeOriginInfo, types: array<int, ChangeType|null>, fields: array<int, array<string, true>>, status: array<int, StatusChange>}>
     */
    private array $groups = [];

    private int $count = 0;

    public function isEmpty(): bool
    {
        return $this->count === 0;
    }

    /**
     * @param array<string, true>|null $fields null if not known
     */
    public function add(ChangedEntity $entity, ChangeType $type, int $id, ?array $fields, ChangeOriginInfo $origin, ?StatusChange $status = null): void
    {
        $key = $entity->value . ':' . $origin->kind->value . ':' . $origin->tokenId . ':' . $origin->name;
        $this->groups[$key] ??= ['entity' => $entity, 'origin' => $origin, 'types' => [], 'fields' => [], 'status' => []];
        $this->put($key, $id, $type, $fields, $status);
    }

    /**
     * Appends later changes.
     */
    public function append(self $later): void
    {
        if ($this->count === 0) {
            $this->groups = $later->groups;
            $this->count = $later->count;

            return;
        }
        foreach ($later->groups as $key => $group) {
            $this->groups[$key] ??= ['entity' => $group['entity'], 'origin' => $group['origin'], 'types' => [], 'fields' => [], 'status' => []];
            foreach ($group['types'] as $id => $type) {
                $this->put($key, $id, $type, $group['fields'][$id] ?? null, $group['status'][$id] ?? null);
            }
        }
    }

    /**
     * Ids of orders that are reported as created or updated without a change of the status.
     *
     * @return list<int>
     */
    public function ordersWithoutStatus(): array
    {
        $ids = [];
        foreach ($this->groups as $group) {
            if ($group['entity'] !== ChangedEntity::Order) {
                continue;
            }
            foreach ($group['types'] as $id => $type) {
                if ($type !== null && $type !== ChangeType::Deleted && !isset($group['status'][$id])) {
                    $ids[$id] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * @param list<int> $ids
     */
    public function removeOrders(array $ids): void
    {
        foreach ($this->groups as $key => $group) {
            if ($group['entity'] !== ChangedEntity::Order) {
                continue;
            }
            foreach ($ids as $id) {
                if (\array_key_exists($id, $group['types'])) {
                    unset($this->groups[$key]['types'][$id], $this->groups[$key]['fields'][$id], $this->groups[$key]['status'][$id]);
                    --$this->count;
                }
            }
        }
    }

    /**
     * @return list<EntityChange>
     */
    public function changes(DateTimeImmutable $time): array
    {
        $changes = [];
        foreach ($this->groups as $group) {
            // Records with and without known fields apart: an empty list means "not known"
            $parts = ['created' => [], 'updated' => [], 'unknown' => [], 'deleted' => []];
            foreach ($group['types'] as $id => $type) {
                if ($type === null) {
                    continue;
                }
                if ($type === ChangeType::Updated && isset($group['status'][$id])) {
                    $changes[] = new EntityChange($group['entity'], $type, [$id], self::names([$group['fields'][$id] ?? []]), $group['origin'], $time, $group['status'][$id]);
                    continue;
                }
                $parts[$type === ChangeType::Updated && !isset($group['fields'][$id]) ? 'unknown' : $type->value][] = $id;
            }
            foreach ($parts as $part => $ids) {
                $type = ChangeType::tryFrom($part) ?? ChangeType::Updated;
                foreach (array_chunk($ids, self::IDS_PER_CHANGE) as $chunk) {
                    $fields = $part === 'updated' ? self::names(array_intersect_key($group['fields'], array_flip($chunk))) : [];
                    $changes[] = new EntityChange($group['entity'], $type, $chunk, $fields, $group['origin'], $time);
                }
            }
        }

        return $changes;
    }

    /**
     * @param array<array<string, true>> $fields
     *
     * @return list<string>
     */
    private static function names(array $fields): array
    {
        $names = array_map(strval(...), array_keys(array_merge([], ...array_values($fields))));
        sort($names);

        return $names;
    }

    /**
     * @param array<string, true>|null $fields
     */
    private function put(string $key, int $id, ?ChangeType $type, ?array $fields, ?StatusChange $status): void
    {
        $group = &$this->groups[$key];
        $known = \array_key_exists($id, $group['types']);
        $before = $group['types'][$id] ?? null;
        $after = $known ? self::merge($before, $type) : $type;
        $group['types'][$id] = $after;
        if ($after === ChangeType::Updated) {
            if ($fields !== null && $this->count <= self::MAX_DETAILED && (!$known || isset($group['fields'][$id]))) {
                $group['fields'][$id] = ($group['fields'][$id] ?? []) + $fields;
            } else {
                unset($group['fields'][$id]);
            }
            if ($status !== null) {
                $status = self::mergeStatus($group['status'][$id] ?? null, $status);
            }
            if ($status !== null) {
                $group['status'][$id] = $status;
            }
        } else {
            unset($group['fields'][$id], $group['status'][$id]);
        }
        if (!$known && ++$this->count === self::MAX_DETAILED + 1) {
            foreach (array_keys($this->groups) as $name) {
                $this->groups[$name]['fields'] = [];
            }
        }
    }

    /**
     * Both changes as one; null: created and deleted again, so nobody needs to know. The parts of a record are often
     * saved before or after the record itself, therefore an update never outweighs the other two.
     */
    private static function merge(?ChangeType $before, ?ChangeType $after): ?ChangeType
    {
        if ($after === null) {
            return null;
        }
        if ($before === null) {
            return $after === ChangeType::Created ? $after : null;
        }

        return match (true) {
            $after === ChangeType::Updated => $before,
            $before === ChangeType::Created && $after === ChangeType::Deleted => null,
            $before === ChangeType::Deleted && $after === ChangeType::Created => ChangeType::Updated,
            default => $after,
        };
    }

    private static function mergeStatus(?StatusChange $before, StatusChange $after): StatusChange
    {
        return $before === null ? $after : new StatusChange(
            $before->orderFrom ?? $after->orderFrom,
            $after->orderTo ?? $before->orderTo,
            $before->paymentFrom ?? $after->paymentFrom,
            $after->paymentTo ?? $before->paymentTo,
        );
    }
}
