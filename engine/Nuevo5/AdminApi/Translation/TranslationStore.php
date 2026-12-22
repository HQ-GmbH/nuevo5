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

namespace Nuevo5\AdminApi\Translation;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware_Components_Translation;

/**
 * Reads and changes the stored translation of one record for one shop. Keys nobody knows here (e.g. from plugins) and
 * the other records of a collective row always stay as they are.
 *
 * The translation component of the core writes the rows. Collective rows are read and written as a whole, because the
 * component fails for a record without an entry; so the keys are the stored ones (the component translates keys only
 * when it handles one record of a collective row).
 *
 * Free text fields are in a row of their own per record: object type = table, key = "__attribute_<column>".
 */
final class TranslationStore
{
    public const ATTRIBUTE_PREFIX = '__attribute_';

    public function __construct(private readonly Connection $connection, private readonly Shopware_Components_Translation $translation)
    {
    }

    /**
     * False for text with characters above U+FFFF, e.g. emojis. The table has the character set "utf8" of MySQL: such
     * a character would shorten the serialized row, so that all translations in it could not be read any more.
     */
    public static function isStorable(mixed $value): bool
    {
        if (\is_array($value)) {
            foreach ($value as $key => $entry) {
                if (!self::isStorable($key) || !self::isStorable($entry)) {
                    return false;
                }
            }

            return true;
        }

        return !\is_string($value) || preg_match('/[\x{10000}-\x{10FFFF}]/u', $value) !== 1;
    }

    /**
     * Stored translation of the record by stored key, [] without one.
     *
     * @return array{values: array<array-key, mixed>, attributes: array<array-key, mixed>}
     */
    public function read(TranslationType $type, int $id, int $shopId): array
    {
        $storage = $type->storage();
        $table = $type->attributeTable();

        return [
            'values' => $this->own($storage, $id, $this->row($storage->objectType, $storage->key($id), $shopId, false) ?? []),
            'attributes' => $table !== null ? $this->row($table, $id, $shopId, false) ?? [] : [],
        ];
    }

    /**
     * Fingerprint of the stored translation, null without one.
     *
     * @param array{values: array<array-key, mixed>, attributes: array<array-key, mixed>} $stored
     */
    public static function changed(array $stored): ?string
    {
        return $stored['values'] === [] && $stored['attributes'] === [] ? null : ChangeGuard::fingerprint($stored);
    }

    /**
     * Changes the given keys; null removes the translation of a key. $check gets the fingerprint of the locked row
     * and throws if the change must not be saved.
     *
     * @param array<string, mixed>    $values     by stored key
     * @param array<string, mixed>    $attributes by column
     * @param callable(?string): void $check
     */
    public function save(TranslationType $type, int $id, int $shopId, array $values, array $attributes, callable $check): void
    {
        $this->connection->transactional(function () use ($type, $id, $shopId, $values, $attributes, $check): void {
            $storage = $type->storage();
            $key = $storage->key($id);
            $table = $type->attributeTable();

            $row = $this->lock($storage->objectType, $key, $shopId);
            $attributeRow = $table !== null ? $this->lock($table, $id, $shopId) : [];
            $own = $this->own($storage, $id, $row);
            $check(self::changed(['values' => $own, 'attributes' => $attributeRow]));

            $own = self::merge($own, $values);
            if ($storage->collective) {
                if ($own === []) {
                    unset($row[$id]);
                } else {
                    $row[$id] = $own;
                }
            } else {
                $row = $own;
            }
            // An empty array removes the row
            $this->translation->write((string) $shopId, $storage->objectType, $key, $row);

            if ($table !== null) {
                $changes = [];
                foreach ($attributes as $column => $value) {
                    $changes[self::ATTRIBUTE_PREFIX . $column] = $value;
                }
                $this->translation->write((string) $shopId, $table, $id, self::merge($attributeRow, $changes));
            }
        });
    }

    /**
     * Removes the translations of a deleted record in all shops, also keys nobody knows here. Call it in the transaction
     * that deletes the record.
     */
    public function remove(TranslationType $type, int $id): void
    {
        foreach ($this->translatedShops($type, $id) as $shopId) {
            $stored = $this->read($type, $id, $shopId);
            $columns = array_map(static fn (int|string $key): string => substr((string) $key, \strlen(self::ATTRIBUTE_PREFIX)), array_keys($stored['attributes']));
            $this->save($type, $id, $shopId, array_fill_keys(array_keys($stored['values']), null), array_fill_keys($columns, null), static function (): void {
            });
        }
    }

    /**
     * Copies the translations of a record to its duplicate, also keys nobody knows here. Call it in the transaction that
     * creates the duplicate.
     */
    public function copy(TranslationType $type, int $id, int $copyId): void
    {
        foreach ($this->translatedShops($type, $id) as $shopId) {
            $stored = $this->read($type, $id, $shopId);
            $attributes = [];
            foreach ($stored['attributes'] as $key => $value) {
                $attributes[substr((string) $key, \strlen(self::ATTRIBUTE_PREFIX))] = $value;
            }
            /** @var array<string, mixed> $values */
            $values = $stored['values'];
            $this->save($type, $copyId, $shopId, $values, $attributes, static function (): void {
            });
        }
    }

    /**
     * Shops with a translation of the record.
     *
     * @return list<int>
     */
    public function translatedShops(TranslationType $type, int $id): array
    {
        $storage = $type->storage();
        $shops = [];
        foreach ($this->rows($storage->objectType, $storage->key($id)) as $shopId => $row) {
            if ($this->own($storage, $id, $row) !== []) {
                $shops[] = $shopId;
            }
        }
        if ($type->attributeTable() !== null) {
            foreach ($this->rows($type->attributeTable(), $id) as $shopId => $row) {
                if ($row !== []) {
                    $shops[] = $shopId;
                }
            }
        }

        return array_values(array_unique($shops));
    }

    /**
     * @param array<array-key, mixed> $stored
     * @param array<string, mixed>    $changes
     *
     * @return array<array-key, mixed>
     */
    private static function merge(array $stored, array $changes): array
    {
        foreach ($changes as $key => $value) {
            if ($value === null) {
                unset($stored[$key]);
            } else {
                $stored[$key] = $value;
            }
        }

        return $stored;
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return array<array-key, mixed>
     */
    private function own(TranslationStorage $storage, int $id, array $row): array
    {
        if (!$storage->collective) {
            return $row;
        }

        return \is_array($row[$id] ?? null) ? $row[$id] : [];
    }

    /**
     * Locks the row until the end of the transaction. A missing row is created first: two users who both looked for
     * it before would block each other when they create it, and one of them would get a database error.
     *
     * @return array<array-key, mixed>
     */
    private function lock(string $objectType, int $key, int $shopId): array
    {
        $this->connection->executeStatement(
            'INSERT INTO s_core_translations (objecttype, objectdata, objectkey, objectlanguage) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE id = id',
            [$objectType, serialize([]), $key, (string) $shopId]
        );

        return $this->row($objectType, $key, $shopId, true) ?? [];
    }

    /**
     * @return array<array-key, mixed>|null null without a row
     */
    private function row(string $objectType, int $key, int $shopId, bool $lock): ?array
    {
        $data = $this->connection->fetchOne(
            'SELECT objectdata FROM s_core_translations WHERE objecttype = ? AND objectkey = ? AND objectlanguage = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$objectType, $key, (string) $shopId]
        );
        if ($data === false) {
            return null;
        }
        $row = $this->decode($objectType, (string) $data);
        if ($row === null && $lock) {
            // Writing would destroy what is stored, in a collective row also the translations of all other records
            throw new ProblemException(409, 'Conflict', 'The stored translation cannot be read, so nothing was changed.', 'about:blank', [], null, ['code' => 'unreadable']);
        }

        return $row ?? [];
    }

    /**
     * @return array<int, array<array-key, mixed>> by shop
     */
    private function rows(string $objectType, int $key): array
    {
        $rows = [];
        $stored = $this->connection->fetchAllAssociative('SELECT objectlanguage, objectdata FROM s_core_translations WHERE objecttype = ? AND objectkey = ?', [$objectType, $key]);
        foreach ($stored as $row) {
            // Rows of old versions can have a language like "en" instead of a shop
            if (ctype_digit((string) $row['objectlanguage'])) {
                $rows[(int) $row['objectlanguage']] = $this->decode($objectType, (string) $row['objectdata']) ?? [];
            }
        }

        return $rows;
    }

    /**
     * @return array<array-key, mixed>|null null if the data cannot be read
     */
    private function decode(string $objectType, string $data): ?array
    {
        if ($data === '' || $data === serialize([])) {
            return [];
        }
        // The core reports broken data as a notice and returns an empty array
        $row = @$this->translation->unFilterData($objectType, $data);

        return \is_array($row) && $row !== [] ? $row : null;
    }
}
