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

namespace Nuevo5\AdminApi\Media;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Models\Media\Media;

/**
 * Tables of the runs of the media manager: s_nuevo5_media_runs and s_nuevo5_media_run_items.
 *
 * Clean-up ("cleanup": unused media go to the trash) and emptying the trash ("trash": media are deleted for good):
 * searching -> checked (a person sees what is concerned and confirms) -> rechecking (what is used by now stays) ->
 * applying -> done; a finished clean-up can be undone (undoing -> undone). Thumbnails ("thumbnails"): running -> done.
 *
 * Cancelling needs no lock: it only changes the status, which the worker reads before each part.
 */
class MediaRuns
{
    public const RUNS = 's_nuevo5_media_runs';

    public const ITEMS = 's_nuevo5_media_run_items';

    public const CLEANUP = 'cleanup';
    public const TRASH = 'trash';
    public const THUMBNAILS = 'thumbnails';

    public const SEARCHING = 'searching';
    public const CHECKED = 'checked';
    public const RECHECKING = 'rechecking';
    public const APPLYING = 'applying';
    public const UNDOING = 'undoing';
    public const RUNNING = 'running';
    public const DONE = 'done';
    public const UNDONE = 'undone';
    public const CANCELLED = 'cancelled';

    /**
     * Statuses in which the worker has something to do.
     */
    public const WORKING = [self::SEARCHING, self::RECHECKING, self::APPLYING, self::UNDOING, self::RUNNING];

    /**
     * Nothing found, used, cannot be checked reliably, uploaded only just now.
     */
    public const STATES = ['unused', 'used', 'unsure', 'recent'];

    /**
     * What happened to a medium: moved or deleted, brought back, kept because it is used by now, kept because somebody
     * changed or deleted it meanwhile, error.
     */
    public const RESULTS = ['done', 'undone', 'used', 'changed', 'failed'];

    /**
     * Media uploaded today or yesterday are left alone: they are often used only later.
     */
    public const RECENT_DAYS = 1;

    private const CREATE_LOCK = 'nuevo5_media_run_create';

    private const LOCK_PREFIX = 'nuevo5_media_run_';

    private const CHUNK = 1000;

    /**
     * Names that are found reliably in texts, as {@see \Nuevo5\Components\Media\MediaReferenceScanner::stem()}.
     */
    private const SAFE = "SUBSTRING_INDEX(m.path, '/', -1) REGEXP '^[A-Za-z0-9_-]+[.][A-Za-z0-9]{1,10}$'";

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Creates a clean-up of the albums that take part in it, or of some of them.
     *
     * @param list<int>|null                                   $albumIds
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     */
    public function createCleanup(?array $albumIds, array $user): int
    {
        $recent = (new DateTimeImmutable('-' . self::RECENT_DAYS . ' days'))->format('Y-m-d');

        return $this->create(self::CLEANUP, self::SEARCHING, $user, null, function (int $runId) use ($albumIds, $recent): int {
            return (int) $this->connection->executeStatement(
                self::insertItems("CASE WHEN m.created >= ? THEN 'recent' WHEN " . self::SAFE . " THEN 'unused' ELSE 'unsure' END") . '
                 INNER JOIN s_media_album a ON a.id = m.albumID
                 WHERE a.garbage_collectable = 1 AND a.id <> ' . MediaLibrary::TRASH_ALBUM_ID . ($albumIds !== null ? ' AND a.id IN (?)' : ''),
                $albumIds !== null ? [$runId, $recent, $albumIds] : [$runId, $recent],
                $albumIds !== null ? [2 => ArrayParameterType::INTEGER] : []
            );
        });
    }

    /**
     * Creates a run that deletes the media of the trash for good, or some of them.
     *
     * @param list<int>|null                                   $mediaIds
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     */
    public function createTrash(?array $mediaIds, array $user): int
    {
        return $this->create(self::TRASH, self::SEARCHING, $user, null, function (int $runId) use ($mediaIds): int {
            return (int) $this->connection->executeStatement(
                self::insertItems('CASE WHEN ' . self::SAFE . " THEN 'unused' ELSE 'unsure' END")
                . ' WHERE m.albumID = ' . MediaLibrary::TRASH_ALBUM_ID . ($mediaIds !== null ? ' AND m.id IN (?)' : ''),
                $mediaIds !== null ? [$runId, $mediaIds] : [$runId],
                $mediaIds !== null ? [1 => ArrayParameterType::INTEGER] : []
            );
        });
    }

    /**
     * Creates the thumbnails of an album again.
     *
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     */
    public function createThumbnails(int $albumId, array $user): int
    {
        return $this->create(self::THUMBNAILS, self::RUNNING, $user, $albumId, fn (): int => (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM s_media WHERE albumID = ? AND type = ?',
            [$albumId, Media::TYPE_IMAGE]
        ));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $runId): ?array
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . self::RUNS . ' WHERE id = ?', [$runId]);

        return $run === false ? null : $run;
    }

    /**
     * Latest runs of the given types, newest first.
     *
     * @param list<string> $types
     *
     * @return list<array<string, mixed>>
     */
    public function latest(array $types, int $limit): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT * FROM ' . self::RUNS . ' WHERE type IN (?) ORDER BY id DESC LIMIT ' . max(1, $limit),
            [$types],
            [ArrayParameterType::STRING]
        );
    }

    /**
     * @return array{states: array<string, int>, results: array<string, int>, selected: int, selectedSize: int, total: int}
     */
    public function counts(int $runId): array
    {
        $counts = ['states' => array_fill_keys(self::STATES, 0), 'results' => array_fill_keys(self::RESULTS, 0), 'selected' => 0, 'selectedSize' => 0, 'total' => 0];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT state, result, SUM(selected) AS chosen, SUM(IF(selected = 1, file_size, 0)) AS size, COUNT(*) AS media FROM ' . self::ITEMS . ' WHERE run_id = ? GROUP BY state, result',
            [$runId]
        ) as $row) {
            $media = (int) $row['media'];
            $counts['states'][(string) $row['state']] = ($counts['states'][(string) $row['state']] ?? 0) + $media;
            // "forced" is only a mark while a run searches again
            if (isset($counts['results'][(string) $row['result']])) {
                $counts['results'][(string) $row['result']] += $media;
            }
            $counts['selected'] += (int) $row['chosen'];
            $counts['selectedSize'] += (int) $row['size'];
            $counts['total'] += $media;
        }

        return $counts;
    }

    /**
     * Media of a run with the columns {@see MediaLibrary::present()} needs; deleted ones have only their name.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function items(int $runId, ?string $state, ?string $result, ?string $search, int $page, int $limit): array
    {
        $where = 'i.run_id = ?';
        $parameters = [$runId];
        foreach (['state' => $state, 'result' => $result] as $column => $value) {
            if ($value !== null) {
                $where .= ' AND i.' . $column . ' = ?';
                $parameters[] = $value;
            }
        }
        if ($search !== null) {
            $where .= ' AND i.name LIKE ?';
            $parameters[] = '%' . addcslashes($search, '%_\\') . '%';
        }

        return [
            'items' => $this->connection->fetchAllAssociative(
                'SELECT i.media_id, i.name AS item_name, i.file_size AS item_size, i.state, i.source, i.selected, i.result, o.name AS item_album,
                        m.id, m.name, m.description, m.extension, m.path, m.type, m.file_size, m.width, m.height, m.albumID, a.name AS album_name, m.created
                 FROM ' . self::ITEMS . ' i
                 LEFT JOIN s_media m ON m.id = i.media_id
                 LEFT JOIN s_media_album a ON a.id = m.albumID
                 LEFT JOIN s_media_album o ON o.id = i.album_id
                 WHERE ' . $where . ' ORDER BY i.media_id DESC LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
                $parameters
            ),
            'total' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' i WHERE ' . $where, $parameters),
        ];
    }

    /**
     * Media found by the search become "used"; $source is the table of the reference.
     *
     * @param list<string> $stems
     * @param list<int>    $ids
     */
    public function markUsed(int $runId, array $stems, array $ids, string $source): void
    {
        foreach (['stem' => $stems, 'media_id' => $ids] as $column => $values) {
            foreach (array_chunk($values, self::CHUNK) as $chunk) {
                $this->connection->executeStatement(
                    'UPDATE ' . self::ITEMS . " SET state = 'used', source = ? WHERE run_id = ? AND state = 'unused' AND " . $column . ' IN (?)',
                    [$source, $runId, $chunk],
                    [2 => $column === 'stem' ? ArrayParameterType::STRING : ArrayParameterType::INTEGER]
                );
            }
        }
    }

    /**
     * Where the search goes on: a table and the row in it.
     */
    public function saveSearch(int $runId, ?string $table, ?int $row, int $position, int $total): void
    {
        $this->connection->update(self::RUNS, ['cursor_table' => $table, 'cursor_id' => $row, 'position' => $position, 'total' => $total], ['id' => $runId]);
    }

    /**
     * Ends the first search: the unused media are selected and wait for the confirmation.
     */
    public function searched(int $runId): void
    {
        $this->connection->transactional(function () use ($runId): void {
            if ($this->advance($runId, self::SEARCHING, self::CHECKED, false)) {
                $this->connection->executeStatement('UPDATE ' . self::ITEMS . " SET selected = 1 WHERE run_id = ? AND state = 'unused'", [$runId]);
            }
        });
    }

    /**
     * Ends the second search. Media that are used by now stay; those a person chose although they are used do not.
     */
    public function rechecked(int $runId): void
    {
        $this->connection->transactional(function () use ($runId): void {
            // Those chosen although used are "forced", see confirm()
            $this->connection->executeStatement('UPDATE ' . self::ITEMS . " SET selected = 0, result = 'used' WHERE run_id = ? AND selected = 1 AND state = 'used' AND result IS NULL", [$runId]);
            $this->connection->executeStatement('UPDATE ' . self::ITEMS . " SET result = NULL WHERE run_id = ? AND selected = 1 AND result = 'forced'", [$runId]);
            if ($this->advance($runId, self::RECHECKING, self::APPLYING, true)) {
                $this->connection->executeStatement(
                    'UPDATE ' . self::RUNS . ' r SET r.total = (SELECT COUNT(*) FROM ' . self::ITEMS . ' i WHERE i.run_id = r.id AND i.selected = 1) WHERE r.id = ?',
                    [$runId]
                );
            }
        });
    }

    /**
     * Selects or deselects media before the confirmation. In a clean-up only unused media can be selected, in the trash
     * also used ones.
     *
     * @param list<int> $mediaIds
     */
    public function select(int $runId, array $mediaIds, bool $selected): void
    {
        $run = $this->require($runId, [self::CHECKED]);
        $this->connection->executeStatement(
            'UPDATE ' . self::ITEMS . ' SET selected = ? WHERE run_id = ? AND media_id IN (?)' . ($selected && $run['type'] === self::CLEANUP ? " AND state = 'unused'" : ''),
            [$selected ? 1 : 0, $runId, $mediaIds],
            [2 => ArrayParameterType::INTEGER]
        );
    }

    /**
     * Confirms the selection: the worker searches again and then moves or deletes the media.
     *
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     */
    public function confirm(int $runId, array $user): void
    {
        $this->require($runId, [self::CHECKED]);
        $this->connection->transactional(function () use ($runId, $user): void {
            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' WHERE run_id = ? AND selected = 1', [$runId]) === 0) {
                throw self::conflict('No medium is selected.', 'nothing_selected');
            }
            // Chosen although used: the second search must not take them out again
            $this->connection->executeStatement('UPDATE ' . self::ITEMS . " SET result = 'forced' WHERE run_id = ? AND selected = 1 AND state <> 'unused'", [$runId]);
            $this->restart($runId, self::CHECKED, self::RECHECKING, $user);
        });
    }

    /**
     * Brings the media of a clean-up back to their albums.
     *
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     */
    public function undo(int $runId, array $user): void
    {
        $run = $this->require($runId, [self::DONE, self::CANCELLED]);
        $moved = $this->counts($runId)['results']['done'];
        if ($run['type'] !== self::CLEANUP || $moved === 0) {
            throw self::conflict('Nothing of this run can be undone.', 'not_undoable');
        }
        $this->restart($runId, (string) $run['status'], self::UNDOING, $user, $moved);
    }

    /**
     * Ends a run; what is done already stays.
     */
    public function cancel(int $runId): void
    {
        $this->require($runId, [self::CHECKED, ...self::WORKING]);
        $this->connection->executeStatement(
            'UPDATE ' . self::RUNS . ' SET status = ?, finished_at = ?, background = 0, background_error = NULL WHERE id = ? AND status NOT IN (?)',
            [self::CANCELLED, self::now(), $runId, [self::DONE, self::UNDONE, self::CANCELLED]],
            [3 => ArrayParameterType::STRING]
        );
    }

    /**
     * Hands a run the worker stopped to the background again.
     *
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     */
    public function resume(int $runId, array $user): void
    {
        $this->require($runId, self::WORKING);
        $this->connection->update(self::RUNS, ['background' => 1, 'background_error' => null, 'user_id' => $user['userId'], 'token_id' => $user['tokenId']], ['id' => $runId]);
    }

    /**
     * Moves the next selected media of a clean-up to the trash, directly in the table as the clean-up of the core does:
     * the files and thumbnails stay where they are, so a use that was not found keeps working. Media somebody moved
     * meanwhile stay.
     *
     * @return int number of media worked on, 0 at the end
     */
    public function moveToTrash(int $runId, int $limit): int
    {
        return $this->connection->transactional(function () use ($runId, $limit): int {
            $ids = $this->next($runId, $limit);
            if ($ids === []) {
                return 0;
            }
            $types = [1 => ArrayParameterType::INTEGER];
            $where = ' WHERE i.run_id = ? AND i.media_id IN (?)';
            $this->connection->executeStatement(
                'UPDATE ' . self::ITEMS . ' i INNER JOIN s_media m ON m.id = i.media_id SET m.albumID = ' . MediaLibrary::TRASH_ALBUM_ID . ", i.result = 'done'" . $where . ' AND m.albumID = i.album_id',
                [$runId, $ids],
                $types
            );
            $this->connection->executeStatement('UPDATE ' . self::ITEMS . " i SET i.result = 'changed'" . $where . ' AND i.result IS NULL', [$runId, $ids], $types);
            $this->progress($runId, \count($ids));

            return \count($ids);
        });
    }

    /**
     * Brings the next media back to their albums, to "Unsortiert" if the album was deleted. Media that are no longer in
     * the trash stay where they are.
     */
    public function moveBack(int $runId, int $limit): int
    {
        return $this->connection->transactional(function () use ($runId, $limit): int {
            $ids = array_map('intval', $this->connection->fetchFirstColumn('SELECT media_id FROM ' . self::ITEMS . " WHERE run_id = ? AND result = 'done' ORDER BY media_id LIMIT " . $limit, [$runId]));
            if ($ids === []) {
                return 0;
            }
            $this->connection->executeStatement(
                'UPDATE ' . self::ITEMS . ' i
                 LEFT JOIN s_media m ON m.id = i.media_id AND m.albumID = ' . MediaLibrary::TRASH_ALBUM_ID . '
                 LEFT JOIN s_media_album a ON a.id = i.album_id
                 SET m.albumID = COALESCE(a.id, ' . MediaLibrary::UNSORTED_ALBUM_ID . "), i.result = IF(m.id IS NULL, 'changed', 'undone')
                 WHERE i.run_id = ? AND i.media_id IN (?)",
                [$runId, $ids],
                [1 => ArrayParameterType::INTEGER]
            );
            $this->progress($runId, \count($ids));

            return \count($ids);
        });
    }

    /**
     * Next selected media without a result.
     *
     * @return list<int>
     */
    public function next(int $runId, int $limit): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT media_id FROM ' . self::ITEMS . ' WHERE run_id = ? AND selected = 1 AND result IS NULL ORDER BY media_id LIMIT ' . $limit, [$runId]));
    }

    public function result(int $runId, int $mediaId, string $result): void
    {
        $this->connection->update(self::ITEMS, ['result' => $result], ['run_id' => $runId, 'media_id' => $mediaId]);
    }

    public function progress(int $runId, int $count): void
    {
        $this->connection->executeStatement('UPDATE ' . self::RUNS . ' SET position = position + ? WHERE id = ?', [$count, $runId]);
    }

    /**
     * Next image for its thumbnails. It counts as worked on before the work begins: if an image ends the process (e.g.
     * too large for the memory), the next worker goes on with the one after it.
     */
    public function nextImage(int $runId, int $albumId, ?int $after): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM s_media WHERE albumID = ? AND type = ? AND id > ? ORDER BY id LIMIT 1', [$albumId, Media::TYPE_IMAGE, $after ?? 0]);
        if ($id === false) {
            return null;
        }
        $this->connection->executeStatement('UPDATE ' . self::RUNS . ' SET cursor_id = ?, position = position + 1 WHERE id = ?', [(int) $id, $runId]);
        $this->connection->executeStatement(
            'INSERT IGNORE INTO ' . self::ITEMS . " (run_id, media_id, album_id, name, state, result) SELECT ?, id, albumID, LEFT(name, 255), 'used', 'failed' FROM s_media WHERE id = ?",
            [$runId, (int) $id]
        );

        return (int) $id;
    }

    /**
     * Only images whose thumbnails failed are kept.
     */
    public function imageDone(int $runId, int $mediaId): void
    {
        $this->connection->delete(self::ITEMS, ['run_id' => $runId, 'media_id' => $mediaId]);
    }

    /**
     * Changes the status unless somebody cancelled the run meanwhile.
     */
    public function advance(int $runId, string $from, string $to, bool $background): bool
    {
        return (int) $this->connection->executeStatement(
            'UPDATE ' . self::RUNS . ' SET status = ?, background = ?, finished_at = ?, position = IF(? = 1, 0, position), cursor_table = NULL, cursor_id = NULL WHERE id = ? AND status = ?',
            [$to, $background ? 1 : 0, $background || $to === self::CHECKED ? null : self::now(), $background ? 1 : 0, $runId, $from]
        ) > 0;
    }

    /**
     * @return list<array{id: int, status: string}>
     */
    public function pending(int $limit): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'status' => (string) $row['status']],
            $this->connection->fetchAllAssociative(
                'SELECT id, status FROM ' . self::RUNS . ' WHERE background = 1 AND status IN (?) ORDER BY id LIMIT ' . max(1, $limit),
                [self::WORKING],
                [ArrayParameterType::STRING]
            )
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::RUNS . ' WHERE background = 1 AND status IN (?)', [self::WORKING], [ArrayParameterType::STRING]);
    }

    public function stop(int $runId, string $reason): void
    {
        $this->connection->executeStatement('UPDATE ' . self::RUNS . ' SET background = 0, background_error = ? WHERE id = ? AND background = 1', [$reason, $runId]);
    }

    /**
     * Deletes old runs that are not being worked on.
     */
    public function cleanup(DateTimeImmutable $cutoff): int
    {
        // The rows of the media go with the run (foreign key)
        return (int) $this->connection->executeStatement(
            'DELETE FROM ' . self::RUNS . ' WHERE background = 0 AND COALESCE(finished_at, created_at) < ?',
            [$cutoff->format('Y-m-d H:i:s')]
        );
    }

    /**
     * Runs $work while holding the lock of the run; 409 "busy" if another process has it.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function locked(int $runId, callable $work): mixed
    {
        $name = self::LOCK_PREFIX . $runId;
        if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 0)', [$name]) !== 1) {
            throw self::conflict('The run is being worked on.', 'busy');
        }
        try {
            return $work();
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }

    /**
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     * @param callable(int): int                               $fill adds the media, answers their number
     */
    private function create(string $type, string $status, array $user, ?int $albumId, callable $fill): int
    {
        if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 10)', [self::CREATE_LOCK]) !== 1) {
            throw self::conflict('Another run is being created. Try again in a moment.', 'busy');
        }
        try {
            // Clean-up and trash concern the same media, so only one of them at a time
            $types = $type === self::THUMBNAILS ? [self::THUMBNAILS] : [self::CLEANUP, self::TRASH];
            $open = $this->connection->fetchOne(
                'SELECT id FROM ' . self::RUNS . ' WHERE type IN (?) AND status IN (?)' . ($albumId !== null ? ' AND album_id = ' . $albumId : '') . ' ORDER BY id LIMIT 1',
                [$types, self::WORKING],
                [ArrayParameterType::STRING, ArrayParameterType::STRING]
            );
            if ($open !== false) {
                throw self::conflict('Another run is not finished. Wait for it or cancel it first.', 'run_open', ['runId' => (int) $open]);
            }

            return $this->connection->transactional(function () use ($type, $status, $user, $albumId, $types, $fill): int {
                if ($type !== self::THUMBNAILS) {
                    // A result nobody confirmed is outdated by the new search
                    $this->connection->executeStatement(
                        'UPDATE ' . self::RUNS . ' SET status = ?, finished_at = ? WHERE type IN (?) AND status = ?',
                        [self::CANCELLED, self::now(), $types, self::CHECKED],
                        [2 => ArrayParameterType::STRING]
                    );
                }
                $this->connection->insert(self::RUNS, [
                    'type' => $type,
                    'status' => $status,
                    'user_id' => $user['userId'],
                    'token_id' => $user['tokenId'],
                    'user_name' => $user['name'],
                    'created_at' => self::now(),
                    'album_id' => $albumId,
                    'background' => 1,
                ]);
                $runId = (int) $this->connection->lastInsertId();
                $media = $fill($runId);
                if ($type === self::THUMBNAILS) {
                    $this->connection->update(self::RUNS, ['total' => $media], ['id' => $runId]);
                }

                return $runId;
            });
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [self::CREATE_LOCK]);
        }
    }

    /**
     * @param array{userId: ?int, tokenId: ?int, name: string} $user
     */
    private function restart(int $runId, string $from, string $to, array $user, int $total = 0): void
    {
        $changed = $this->connection->executeStatement(
            'UPDATE ' . self::RUNS . ' SET status = ?, background = 1, background_error = NULL, finished_at = NULL, position = 0, total = ?, cursor_table = NULL, cursor_id = NULL, user_id = ?, token_id = ? WHERE id = ? AND status = ?',
            [$to, $total, $user['userId'], $user['tokenId'], $runId, $from]
        );
        if ((int) $changed === 0) {
            throw self::conflict('The run is in another state by now.', 'closed');
        }
    }

    /**
     * @param list<string> $statuses
     *
     * @return array<string, mixed>
     */
    private function require(int $runId, array $statuses): array
    {
        $run = $this->find($runId) ?? throw ProblemException::notFound('Unknown run.');
        if (!\in_array($run['status'], $statuses, true)) {
            throw self::conflict('The run is in another state by now.', 'closed');
        }

        return $run;
    }

    private static function insertItems(string $state): string
    {
        return 'INSERT INTO ' . self::ITEMS . ' (run_id, media_id, album_id, name, stem, file_size, state)
                SELECT ?, m.id, m.albumID, LEFT(m.name, 255), IF(' . self::SAFE . ", LOWER(SUBSTRING_INDEX(SUBSTRING_INDEX(m.path, '/', -1), '.', 1)), ''), COALESCE(m.file_size, 0), " . $state . '
                FROM s_media m';
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    /**
     * @param array<string, int> $extra
     */
    private static function conflict(string $detail, string $code, array $extra = []): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code] + $extra);
    }
}
