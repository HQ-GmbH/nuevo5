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

namespace Nuevo5\DemoData;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use LogicException;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;

/**
 * Notes of the records install() has created: table, id and a fingerprint of all their values. A record whose fingerprint
 * is still the same has not been changed by anybody. Records without a note belong to the operator.
 *
 * @phpstan-import-type Row from DemoDataStructure
 */
final class DemoDataRecords
{
    public const TABLE = 's_nuevo5_demo_records';

    /**
     * Columns that are not part of the fingerprint because they change without the operator.
     */
    public const IGNORED = [
        'written by the shop with every save, also without a change' => [
            's_articles' => ['changetime'],
            's_articles_supplier' => ['changed'],
            's_categories' => ['changed'],
            's_emotion' => ['modified'],
            's_core_snippets' => ['updated'],
        ],
        'flag of the import and export of texts, not a value' => [
            's_core_snippets' => ['dirty'],
            's_core_translations' => ['dirty'],
        ],
        'counters' => [
            's_articles_details' => ['sales'],
            's_article_configurator_templates' => ['impressions', 'sales'],
            's_blog' => ['views'],
        ],
        'stock: a test order changes it' => [
            's_articles_details' => ['instock'],
        ],
        'position in the tree: the shop renews it when other categories change' => [
            's_categories' => ['left', 'right'],
        ],
    ];

    /**
     * @param Closure(): MediaServiceInterface $media
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly DemoDataSchema $schema,
        private readonly DemoDataStructure $structure,
        private readonly Closure $media,
    ) {
    }

    /**
     * Whether something the notes name is still there.
     */
    public function exist(): bool
    {
        foreach ($this->notes() as $table => $notes) {
            if ($this->connection->fetchOne('SELECT 1 FROM `' . $table . '` WHERE id IN (?) LIMIT 1', [array_keys($notes)], [ArrayParameterType::INTEGER]) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, array<int, string>> table => id => fingerprint
     */
    public function notes(): array
    {
        $notes = [];
        foreach ($this->connection->fetchAllNumeric('SELECT record_table, record_id, fingerprint FROM ' . self::TABLE . ' ORDER BY record_table, record_id') as [$table, $id, $fingerprint]) {
            if (isset(DemoDataStructure::TYPES[(string) $table])) {
                $notes[(string) $table][(int) $id] = (string) $fingerprint;
            }
        }

        return $notes;
    }

    /**
     * Creates a record and its note, both or none.
     *
     * @param callable(): int $create returns the id
     */
    public function create(string $table, callable $create): int
    {
        return $this->connection->transactional(function () use ($table, $create): int {
            $id = $create();
            $this->note($table, $id);

            return $id;
        });
    }

    /**
     * Completes a record of the demo data. One that the operator has changed in the meantime stays as it is.
     *
     * @param callable(): void $change
     */
    public function change(string $table, int $id, callable $change): bool
    {
        return $this->connection->transactional(function () use ($table, $id, $change): bool {
            $this->structure->lock($table, [$id]);
            if (!$this->isUnchanged($table, $id)) {
                return false;
            }
            $change();
            $this->note($table, $id);

            return true;
        });
    }

    public function isUnchanged(string $table, int $id): bool
    {
        $noted = $this->connection->fetchOne('SELECT fingerprint FROM ' . self::TABLE . ' WHERE record_table = ? AND record_id = ?', [$table, $id]);

        return $noted !== false && $noted === ($this->fingerprints($table, $this->structure->rows($table, [$id]))[$id] ?? null);
    }

    /**
     * @param list<int> $ids
     */
    public function forget(string $table, array $ids): void
    {
        $this->connection->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE record_table = ? AND record_id IN (?)', [$table, $ids], [1 => ArrayParameterType::INTEGER]);
    }

    public function forgetAll(): void
    {
        $this->connection->executeStatement('DELETE FROM ' . self::TABLE);
    }

    /**
     * Fingerprints of all values of records and their rows. Left out are keys, IGNORED and values that equal the default
     * of their column: a column added by an update or a plugin is no change.
     *
     * @param list<Row> $rows of records of this table
     *
     * @return array<int, string> by id; a record that is gone has none
     */
    public function fingerprints(string $root, array $rows): array
    {
        $values = [];
        foreach ($rows as $row) {
            if (!$row['counted']) {
                continue;
            }
            $content = $this->content($row, $row['alias'] === $root);
            if ($content === null) {
                continue;
            }
            foreach ($row['owners'] as $id) {
                $values[$id][$row['alias']][] = $content;
            }
        }
        $fingerprints = [];
        foreach ($values as $id => $tables) {
            if (!isset($tables[$root])) {
                continue;
            }
            ksort($tables);
            foreach ($tables as &$contents) {
                sort($contents);
            }
            unset($contents);
            $fingerprints[$id] = hash('sha256', json_encode($tables, \JSON_THROW_ON_ERROR));
        }

        return $fingerprints;
    }

    private function note(string $table, int $id): void
    {
        $fingerprint = $this->fingerprints($table, $this->structure->rows($table, [$id]))[$id] ?? throw new LogicException(sprintf('The new record %d in %s is missing.', $id, $table));
        $this->connection->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (record_table, record_id, fingerprint) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE fingerprint = VALUES(fingerprint)',
            [$table, $id, $fingerprint]
        );
    }

    /**
     * @param Row $row
     *
     * @return string|null null: an empty row, as saving without a change can create it
     */
    private function content(array $row, bool $isRecord): ?string
    {
        $table = $row['table'];
        $values = [];
        foreach ($row['values'] as $column => $value) {
            if ($column !== 'id' && !self::isIgnored($table, $column) && !$this->schema->isDefault($table, $column, $value)) {
                $values[$column] = $value;
            }
        }
        if (!$isRecord && str_ends_with($table, '_attributes') && array_diff(array_keys($values), DemoDataStructure::keys($table)) === []) {
            return null;
        }
        if ($table === DemoDataStructure::MEDIA) {
            $media = ($this->media)();
            $path = (string) $row['values']['path'];
            $values['file'] = $path !== '' && $media->has($path) ? hash('sha256', (string) $media->read($path)) : null;
        }
        ksort($values);

        return json_encode($values, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private static function isIgnored(string $table, string $column): bool
    {
        foreach (self::IGNORED as $tables) {
            if (\in_array($column, $tables[$table] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
}
