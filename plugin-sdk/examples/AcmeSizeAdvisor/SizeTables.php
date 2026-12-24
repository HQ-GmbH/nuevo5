<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Size tables, their rows and the articles they belong to. The only class of the plugin that writes to its tables.
 *
 * @phpstan-type SizeRow array{size: string, chest: array{int, int}, waist: array{int, int}, hip: array{int, int}}
 */
final class SizeTables
{
    public const MEASURES = ['chest', 'waist', 'hip'];

    private const MAX_ROWS = 100;

    public function __construct(private readonly Connection $connection, private readonly Enlight_Event_EventManager $events)
    {
    }

    /**
     * @return list<array{id: int, name: string, rows: int, articles: int}>
     */
    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT t.id, t.name,
                (SELECT COUNT(*) FROM acme_size_row r WHERE r.table_id = t.id) AS row_count,
                (SELECT COUNT(*) FROM acme_size_table_article a WHERE a.table_id = t.id) AS article_count
             FROM acme_size_table t ORDER BY t.name, t.id LIMIT 1000'
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'], 'name' => (string) $row['name'], 'rows' => (int) $row['row_count'], 'articles' => (int) $row['article_count'],
        ], $rows);
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    public function options(): array
    {
        return array_map(static fn (array $table): array => ['value' => $table['id'], 'label' => $table['name']], $this->all());
    }

    public function exists(int $id): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM acme_size_table WHERE id = ?', [$id]) !== false;
    }

    /**
     * @return array{id: int, name: string, rows: list<SizeRow>}|null
     */
    public function find(int $id): ?array
    {
        $name = $this->connection->fetchOne('SELECT name FROM acme_size_table WHERE id = ?', [$id]);
        if ($name === false) {
            return null;
        }
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM acme_size_row WHERE table_id = ? ORDER BY id', [$id]);

        return ['id' => $id, 'name' => (string) $name, 'rows' => array_map(static fn (array $row): array => [
            'size' => (string) $row['size'],
            'chest' => [(int) $row['chest_from'], (int) $row['chest_to']],
            'waist' => [(int) $row['waist_from'], (int) $row['waist_to']],
            'hip' => [(int) $row['hip_from'], (int) $row['hip_to']],
        ], $rows)];
    }

    /**
     * Checks what a user or another service sent. Everything else in the plugin relies on it.
     *
     * @param array<mixed> $data
     *
     * @return array{name: string, rows: list<SizeRow>}
     */
    public static function read(array $data): array
    {
        $errors = [];
        $name = \is_string($data['name'] ?? null) ? trim($data['name']) : '';
        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = ['field' => 'name', 'code' => $name === '' ? 'required' : 'invalid'];
        }
        $sent = $data['rows'] ?? [];
        if (!\is_array($sent) || !array_is_list($sent) || \count($sent) > self::MAX_ROWS) {
            throw ProblemException::invalidFields([...$errors, ['field' => 'rows', 'code' => 'invalid']]);
        }
        $rows = [];
        foreach ($sent as $index => $values) {
            $values = \is_array($values) ? $values : [];
            $size = \is_string($values['size'] ?? null) ? trim($values['size']) : '';
            if ($size === '' || mb_strlen($size) > 20) {
                $errors[] = ['field' => 'rows.' . $index . '.size', 'code' => $size === '' ? 'required' : 'invalid'];
            }
            $row = ['size' => $size];
            foreach (self::MEASURES as $measure) {
                [$from, $to] = \is_array($values[$measure] ?? null) && \count($values[$measure]) === 2 ? array_values($values[$measure]) : [null, null];
                if (!\is_int($from) || !\is_int($to) || $from < 1 || $to > 300 || $from > $to) {
                    $errors[] = ['field' => 'rows.' . $index . '.' . $measure, 'code' => 'invalid'];
                }
                $row[$measure] = [(int) $from, (int) $to];
            }
            $rows[] = $row;
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['name' => $name, 'rows' => $rows];
    }

    /**
     * @param array{name: string, rows: list<SizeRow>} $table as read() returns it
     *
     * @return int id of the table
     */
    public function save(?int $id, array $table): int
    {
        try {
            $id = $this->connection->transactional(function (Connection $connection) use ($id, $table): int {
                if ($id === null) {
                    $connection->insert('acme_size_table', ['name' => $table['name']]);
                    $id = (int) $connection->lastInsertId();
                } else {
                    // Two users at the same time: the second one waits here instead of mixing the rows
                    if ($connection->fetchOne('SELECT id FROM acme_size_table WHERE id = ? FOR UPDATE', [$id]) === false) {
                        throw ProblemException::notFound();
                    }
                    $connection->update('acme_size_table', ['name' => $table['name']], ['id' => $id]);
                    $connection->delete('acme_size_row', ['table_id' => $id]);
                }
                foreach ($table['rows'] as $row) {
                    $values = ['table_id' => $id, 'size' => $row['size']];
                    foreach (self::MEASURES as $measure) {
                        [$values[$measure . '_from'], $values[$measure . '_to']] = $row[$measure];
                    }
                    $connection->insert('acme_size_row', $values);
                }

                return $id;
            });
        } catch (UniqueConstraintViolationException) {
            throw ProblemException::invalidFields([['field' => 'name', 'code' => 'taken']]);
        }
        $this->refreshShop($id);

        return $id;
    }

    /**
     * @param array{name: string, rows: list<SizeRow>} $table as read() returns it
     */
    public function saveByName(array $table): int
    {
        $id = $this->connection->fetchOne('SELECT id FROM acme_size_table WHERE name = ?', [$table['name']]);

        return $this->save($id === false ? null : (int) $id, $table);
    }

    public function delete(int $id): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($id): void {
            $connection->delete('acme_size_table_article', ['table_id' => $id]);
            $connection->delete('acme_size_row', ['table_id' => $id]);
            $connection->delete('acme_size_table', ['id' => $id]);
        });
        $this->refreshShop($id);
    }

    public function ofArticle(int $articleId): ?int
    {
        $id = $this->connection->fetchOne('SELECT table_id FROM acme_size_table_article WHERE article_id = ?', [$articleId]);

        return $id === false ? null : (int) $id;
    }

    /**
     * @param list<int> $articleIds
     *
     * @return list<int> articles that no longer exist
     */
    public function assign(array $articleIds, int $tableId): array
    {
        $known = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_articles WHERE id IN (:ids)', ['ids' => $articleIds], ['ids' => ArrayParameterType::INTEGER]));
        $this->connection->transactional(static function (Connection $connection) use ($known, $tableId): void {
            foreach ($known as $articleId) {
                $connection->executeStatement(
                    'INSERT INTO acme_size_table_article (article_id, table_id, created_at) VALUES (:article, :table, :now)
                     ON DUPLICATE KEY UPDATE created_at = IF(table_id = :table, created_at, :now), table_id = :table',
                    ['article' => $articleId, 'table' => $tableId, 'now' => date('Y-m-d H:i:s')]
                );
            }
        });

        return array_values(array_diff($articleIds, $known));
    }

    /**
     * @param list<int> $articleIds
     *
     * @return int how many had a table
     */
    public function remove(array $articleIds): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM acme_size_table_article WHERE article_id IN (:ids)', ['ids' => $articleIds], ['ids' => ArrayParameterType::INTEGER]);
    }

    /**
     * Shopping worlds with the table come out of the HTTP cache of the shop.
     */
    private function refreshShop(int $id): void
    {
        $emotionIds = $this->connection->fetchFirstColumn(
            "SELECT DISTINCT v.emotionID FROM s_emotion_element_value v
             INNER JOIN s_library_component_field f ON f.id = v.fieldID AND f.name = 'table_id'
             INNER JOIN s_library_component c ON c.id = f.componentID AND c.x_type = 'acme-size-table'
             WHERE v.value = ?",
            [(string) $id]
        );
        foreach ($emotionIds as $emotionId) {
            $this->events->notify('Shopware_Plugins_HttpCache_InvalidateCacheId', ['cacheId' => 'e' . $emotionId]);
        }
    }
}
