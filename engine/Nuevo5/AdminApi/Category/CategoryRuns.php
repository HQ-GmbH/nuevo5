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

namespace Nuevo5\AdminApi\Category;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;

/**
 * What follows a change of the category tree (docs/backend/categories.md): paths, articles shown, pages in the HTTP
 * cache and SEO URLs of a category and everything below it, and the articles a first subcategory takes over.
 *
 * Small branches are finished within the request, larger ones by the background worker (table
 * s_nuevo5_category_runs, migration 3202). A run only carries out what was permitted when it was created, so it goes
 * on even if the user is locked in the meantime; otherwise the tree would stay half finished. Each step can be
 * repeated, also after an abort.
 */
class CategoryRuns implements OwnTableRunHandler, RunProgressProvider
{
    public const TYPE = 'category_tree';

    public const TABLE = 's_nuevo5_category_runs';

    public const LOCK_PREFIX = 'nuevo5_category_run_';

    public const KIND_MOVE = 'move';

    public const KIND_RENAME = 'rename';

    public const KIND_REBUILD = 'rebuild';

    public const KIND_ARTICLES = 'articles';

    /**
     * Up to this number of categories, article assignments and articles taken over the request does everything itself.
     */
    public const DIRECT_CATEGORIES = 20;

    public const DIRECT_ASSIGNMENTS = 20000;

    public const DIRECT_ARTICLES = 100;

    private const STEP_CATEGORIES = 10;

    private const STEP_ARTICLES = 50;

    private const KEEP_DAYS = 30;

    public function __construct(
        private readonly Connection $connection,
        private readonly CategoryPaths $paths,
        private readonly CategoryArticles $articles,
        private readonly ContentRefresh $refresh,
        private readonly CategoryLock $lock,
    ) {
    }

    /**
     * @param list<int> $ids
     */
    public function isLarge(array $ids): bool
    {
        return \count($ids) > self::DIRECT_CATEGORIES || $this->paths->assignmentCount($ids) > self::DIRECT_ASSIGNMENTS;
    }

    /**
     * Hands the work on a branch to the background worker.
     *
     * @param self::KIND_* $kind
     * @param int|null     $sourceId category whose articles are taken over
     *
     * @return int id of the run
     */
    public function create(string $kind, int $categoryId, int $total, ?int $sourceId = null): int
    {
        $this->connection->executeStatement(
            'DELETE FROM ' . self::TABLE . " WHERE status = 'done' AND finished_at < ?",
            [(new DateTimeImmutable('-' . self::KEEP_DAYS . ' days'))->format('Y-m-d H:i:s')]
        );
        $this->connection->insert(self::TABLE, [
            'kind' => $kind,
            'category_id' => $categoryId,
            'source_id' => $sourceId,
            'status' => 'open',
            'background' => 1,
            'total' => $total,
            'created_at' => self::now(),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * Pages and SEO URLs of the categories; call it after the commit.
     *
     * @param list<int> $ids
     */
    public function refresh(array $ids): void
    {
        foreach ($ids as $id) {
            $this->refresh->category($id);
            $this->refresh->seo('category', $id);
        }
    }

    /**
     * Only the pages of a category, if its address stays the same.
     */
    public function refreshPage(int $id): void
    {
        $this->refresh->category($id);
    }

    /**
     * Runs of these categories that stopped after an error: articles still to be taken over go on, the others are
     * closed because the repair that is created now does their work.
     *
     * @param list<int> $categoryIds
     */
    public function recover(array $categoryIds): void
    {
        $types = [ParameterType::STRING, ArrayParameterType::INTEGER];
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . " SET background = 1, background_error = NULL WHERE status = 'open' AND background = 0 AND kind = ? AND category_id IN (?)",
            [self::KIND_ARTICLES, $categoryIds],
            $types
        );
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . " SET status = 'done', finished_at = NOW() WHERE status = 'open' AND background = 0 AND kind <> ? AND category_id IN (?)",
            [self::KIND_ARTICLES, $categoryIds],
            $types
        );
    }

    /**
     * Latest unfinished run of a category, so that a page opened later shows its progress as well.
     */
    public function openRun(int $categoryId): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM ' . self::TABLE . " WHERE category_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1", [$categoryId]);

        return $id !== false ? (int) $id : null;
    }

    /**
     * Whether the worker has not begun with the run, so that the same work is not queued twice.
     */
    public function isWaiting(int $runId): bool
    {
        $run = $this->row($runId);

        return $run !== null && $run['kind'] !== self::KIND_ARTICLES && (int) $run['background'] === 1 && (int) $run['last_id'] === 0;
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return ['open'];
    }

    public function workStep(int $runId, string $status): int
    {
        if ((int) $this->connection->fetchOne('SELECT GET_LOCK(?, 0)', [self::LOCK_PREFIX . $runId]) !== 1) {
            throw new ProblemException(409, 'Conflict', 'Another process works on this run.', extensions: ['code' => 'busy']);
        }
        try {
            $run = $this->row($runId);
            if ($run === null || $run['status'] !== 'open') {
                throw new ProblemException(409, 'Conflict', 'The run is finished.', extensions: ['code' => 'closed']);
            }

            return $run['kind'] === self::KIND_ARTICLES ? $this->articleStep($run) : $this->branchStep($run);
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(?)', [self::LOCK_PREFIX . $runId]);
        }
    }

    public function pendingRuns(int $limit): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'status' => (string) $row['status']],
            $this->connection->fetchAllAssociative('SELECT id, status FROM ' . self::TABLE . " WHERE background = 1 AND status = 'open' ORDER BY id LIMIT " . max(1, $limit))
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . " WHERE background = 1 AND status = 'open'");
    }

    public function runStatus(int $runId): ?string
    {
        $status = $this->connection->fetchOne('SELECT status FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);

        return $status !== false ? (string) $status : null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->connection->update(self::TABLE, ['background' => 0, 'background_error' => $reason], ['id' => $runId]);
    }

    public function runRights(): array
    {
        return [['category', 'read']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->row($runId);

        return $run !== null
            ? RunProgress::ofRow($run, min((int) $run['done'], (int) $run['total']), (int) $run['total'], $run['status'] !== 'open')
            : null;
    }

    /**
     * Next categories of the branch by id. Read again in each step, so that categories created or deleted while the
     * run goes on do not matter.
     *
     * @param array<string, mixed> $run
     */
    private function branchStep(array $run): int
    {
        $after = (int) $run['last_id'];
        $open = array_values(array_filter($this->paths->subtree((int) $run['category_id']), static fn (int $id): bool => $id > $after));
        $ids = \array_slice($open, 0, self::STEP_CATEGORIES);
        foreach ($ids as $id) {
            $this->lock->run(fn () => $this->paths->repair($id), CategoryLock::WORKER_SECONDS);
        }
        $this->refresh($ids);
        $this->progress($run, $ids, \count($open) <= \count($ids));

        return \count($ids);
    }

    /**
     * @param array<string, mixed> $run
     */
    private function articleStep(array $run): int
    {
        $ids = $this->lock->run(
            fn (): array => $this->articles->take((int) $run['source_id'], (int) $run['category_id'], (int) $run['last_id'], self::STEP_ARTICLES),
            CategoryLock::WORKER_SECONDS
        );
        $finished = \count($ids) < self::STEP_ARTICLES;
        if ($finished) {
            $this->refresh->category((int) $run['source_id']);
            $this->refresh->category((int) $run['category_id']);
        }
        $this->progress($run, $ids, $finished);

        return \count($ids);
    }

    /**
     * @param array<string, mixed> $run
     * @param list<int>            $ids
     */
    private function progress(array $run, array $ids, bool $finished): void
    {
        $values = ['done' => (int) $run['done'] + \count($ids)];
        if ($ids !== []) {
            $values['last_id'] = max($ids);
        }
        if ($finished) {
            $values += ['status' => 'done', 'background' => 0, 'finished_at' => self::now()];
        }
        $this->connection->update(self::TABLE, $values, ['id' => (int) $run['id']]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $runId): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$runId]) ?: null;
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
