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

namespace Nuevo5\Components\Backend;

use Shopware\Components\Model\ModelManager;

/**
 * Finds the records a request of the classic backend refers to, before anything is changed.
 */
final class RecordLookup
{
    public function __construct(private readonly ModelManager $models)
    {
    }

    /**
     * A positive whole number, null for everything else (nothing, 0, negative numbers, text, lists)
     */
    public static function id(mixed $value): ?int
    {
        if (!\is_int($value) && !(\is_string($value) && ctype_digit($value))) {
            return null;
        }
        $id = filter_var(\is_string($value) ? ltrim($value, '0') : $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? null : $id;
    }

    /**
     * The Ext JS modules send no id, an empty one or 0 for a record that is not saved yet.
     */
    public static function isNew(mixed $value): bool
    {
        return \in_array($value, [null, '', 0, '0'], true);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function get(string $class, mixed $id, string $snippet, string $message): object
    {
        $id = self::id($id);

        return ($id !== null ? $this->models->find($class, $id) : null) ?? throw new InvalidRecordException($snippet, $message);
    }

    /**
     * Records of an association, sent as list of rows with an id. Nothing sent means none.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     * @param bool            $skipNew ignore rows that are not saved yet
     *
     * @return list<T>
     */
    public function all(string $class, mixed $rows, string $snippet, string $message, bool $skipNew = false): array
    {
        if ($rows === null || $rows === '') {
            return [];
        }
        if (!\is_array($rows)) {
            throw new InvalidRecordException($snippet, $message);
        }
        $records = [];
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                throw new InvalidRecordException($snippet, $message);
            }
            $id = $row['id'] ?? null;
            if ($skipNew && self::isNew($id)) {
                continue;
            }
            $record = $this->get($class, $id, $snippet, $message);
            // A record named twice is assigned once
            $records[self::id($id)] = $record;
        }

        return array_values($records);
    }

    /**
     * Checks a single reference. The stored one stays savable, also if its record is gone.
     *
     * @param class-string $class
     */
    public function assertReference(string $class, mixed $id, mixed $stored, string $snippet, string $message): void
    {
        if (self::isNew($id) || (self::id($id) !== null && self::id($id) === self::id($stored))) {
            return;
        }
        $this->get($class, $id, $snippet, $message);
    }

    /**
     * Fields of a model that are no associations take no lists.
     *
     * @param class-string         $class
     * @param array<string, mixed> $data
     */
    public function assertPlainFields(string $class, array $data): void
    {
        foreach ($this->models->getClassMetadata($class)->getFieldNames() as $field) {
            if (\is_array($data[$field] ?? null)) {
                throw new InvalidRecordException('invalid_values', 'The values are not valid.');
            }
        }
    }
}
