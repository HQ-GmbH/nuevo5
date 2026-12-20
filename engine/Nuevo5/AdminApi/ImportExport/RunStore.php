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

namespace Nuevo5\AdminApi\ImportExport;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Controller\ArticleMassEditController;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Runs of the import and export of articles in the tables of the mass editing (C3c12, migration 3120; column
 * "type" since migration 3180), so that there is one kind of run with steps, progress, lock and retention instead of
 * a second queue: a run fixes its rows when it is created and is worked on in steps of a limited number of rows, by
 * the browser or the console, one request at a time (MySQL lock, the same as the mass editing). Old runs are deleted
 * with the runs of the mass editing after the retention period of the basic settings
 * ({@see \Nuevo5\AdminApi\Article\MassEditRunCleaner}).
 */
final class RunStore
{
    public const TYPE_IMPORT = 'import';

    public const TYPE_EXPORT = 'export';

    public const RUN_LIST = 50;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function connection(): Connection
    {
        return $this->connection;
    }

    /**
     * A run of the given type, or 404.
     *
     * @return array<string, mixed>
     */
    public function run(int $id, string $type): array
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . ArticleMassEditController::RUNS . ' WHERE id = ? AND type = ?', [$id, $type]);
        if ($run === false) {
            throw ProblemException::notFound('Unknown run.');
        }

        return $run;
    }

    /**
     * Runs of a type, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function runs(string $type): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT * FROM ' . ArticleMassEditController::RUNS . ' WHERE type = ? ORDER BY id DESC LIMIT ' . self::RUN_LIST,
            [$type]
        );
    }

    /**
     * Creates a run and answers its id.
     *
     * @param array<string, mixed> $source
     */
    public function insert(string $type, string $status, array $source, int $total, ?int $userId, string $userName): int
    {
        $this->connection->insert(ArticleMassEditController::RUNS, [
            'type' => $type,
            'user_id' => $userId,
            'user_name' => mb_substr($userName, 0, 255),
            'created_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
            'status' => $status,
            'source' => self::json($source),
            'operations' => '[]',
            'total' => $total,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    public function status(int $runId, string $status, bool $finished = false): void
    {
        $this->connection->update(ArticleMassEditController::RUNS, [
            'status' => $status,
            'finished_at' => $finished ? (new DateTimeImmutable())->format('Y-m-d H:i:s') : null,
        ], ['id' => $runId]);
    }

    /**
     * Deletes a run with its rows.
     */
    public function delete(int $runId): void
    {
        $this->connection->delete(ArticleMassEditController::ITEMS, ['run_id' => $runId]);
        $this->connection->delete(ArticleMassEditController::RUNS, ['id' => $runId]);
    }

    public function exists(int $runId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM ' . ArticleMassEditController::RUNS . ' WHERE id = ?', [$runId]) !== false;
    }

    /**
     * Number of rows per state.
     *
     * @return array<int, int>
     */
    public function countByState(int $runId): array
    {
        $counts = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT state, COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? GROUP BY state', [$runId]) as $state => $count) {
            $counts[(int) $state] = (int) $count;
        }

        return $counts;
    }

    /**
     * Runs $work while holding the lock of the run (one request at a time per run; 409 "busy").
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function locked(int $runId, callable $work): mixed
    {
        $name = ArticleMassEditController::LOCK_PREFIX . $runId;
        if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 0)', [$name]) !== 1) {
            throw self::conflict('The run is being worked on by another request.', 'busy');
        }
        try {
            return $work();
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }

    /**
     * @param array<string, mixed> $extra
     */
    public static function conflict(string $detail, string $code, array $extra = []): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code] + $extra);
    }

    /**
     * @param array<mixed> $data
     */
    public static function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * @return array<mixed>
     */
    public static function decode(mixed $value): array
    {
        if (!\is_string($value) || $value === '') {
            return [];
        }
        $data = json_decode($value, true);

        return \is_array($data) ? $data : [];
    }

    public static function dateTime(mixed $value): ?string
    {
        $date = \is_string($value) ? date_create_immutable($value) : false;

        return $date === false ? null : $date->format(DATE_ATOM);
    }

    /**
     * {"background": true} (nothing else) in the body of a step: hand the run to the background worker
     * ({@see \Nuevo5\AdminApi\Runs\BackgroundRuns}) instead of working on a step.
     *
     * @param array<string, mixed> $body
     */
    public static function background(array $body): bool
    {
        if (!\array_key_exists('background', $body)) {
            return false;
        }
        foreach (array_keys($body) as $key) {
            if ($key !== 'background') {
                throw ProblemException::invalidFields([['field' => (string) $key, 'code' => 'unknown']]);
            }
        }
        if ($body['background'] !== true) {
            throw ProblemException::invalidFields([['field' => 'background', 'code' => 'type']]);
        }

        return true;
    }

    /**
     * "background" of the body of a create request (default false).
     *
     * @param array<string, mixed> $body
     */
    public static function createInBackground(array $body): bool
    {
        $background = $body['background'] ?? false;
        if (!\is_bool($background)) {
            throw ProblemException::invalidFields([['field' => 'background', 'code' => 'type']]);
        }

        return $background;
    }

    /**
     * Number of rows of a step from a request body ({"limit": n}).
     *
     * @param array<string, mixed> $body
     */
    public static function limit(array $body, int $default, int $max): int
    {
        foreach (array_keys($body) as $key) {
            if ($key !== 'limit') {
                throw ProblemException::invalidFields([['field' => (string) $key, 'code' => 'unknown']]);
            }
        }
        $limit = $body['limit'] ?? $default;
        if (!\is_int($limit) || $limit < 1 || $limit > $max) {
            throw ProblemException::invalidFields([['field' => 'limit', 'code' => 'type']]);
        }

        return $limit;
    }
}
