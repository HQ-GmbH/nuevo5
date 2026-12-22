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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Nuevo5\Components\Dbal\ShopLock;
use Shopware\Components\CategoryHandling\CategoryDuplicator;

/**
 * Duplicates a category with everything below it: settings, free text fields, blocked customer groups and
 * translations, on request also the assigned articles and their positions set by hand
 * (docs/backend/category-articles.md, tables of migration 3203).
 *
 * The request writes the branch down and creates the copy of the category itself, small branches are finished at once,
 * larger ones by the background worker. The copy stays inactive until everything is there. Each step can be repeated,
 * and the run only does what was permitted when it was created.
 */
class CategoryCopies implements OwnTableRunHandler, RunProgressProvider
{
    public const TYPE = 'category_copy';

    public const TABLE = 's_nuevo5_category_copy_runs';

    public const ENTRIES = 's_nuevo5_category_copy_entries';

    public const LOCK_PREFIX = 'nuevo5_category_copy_';

    private const STEP_CATEGORIES = 10;

    private const KEEP_DAYS = 30;

    private const CHUNK = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly CategoryPaths $paths,
        private readonly CategoryDetails $details,
        private readonly CategoryRuns $runs,
        private readonly CategoryLock $lock,
        private readonly CategoryProductPages $pages,
        private readonly CategoryDuplicator $duplicator,
    ) {
    }

    /**
     * @param string|null $name   null: the name of the category
     * @param bool|null   $active null: as the category
     *
     * @return array{id: int, runId: int|null} the copy, and the run if the worker has to finish it
     */
    public function create(int $id, int $parentId, ?string $name, ?bool $active, bool $articles, bool $manualSorting): array
    {
        [$copyId, $runId, $large] = $this->lock->run(fn (): array => $this->connection->transactional(function () use ($id, $parentId, $name, $active, $articles, $manualSorting): array {
            $row = $this->details->row($id, true) ?? throw ProblemException::notFound('Unknown category.');
            $name ??= (string) $row['description'];
            $entries = $this->branch($id);
            $this->assertPossible($parentId, $name, $entries);
            $large = \count($entries) > CategoryRuns::DIRECT_CATEGORIES || ($articles && $this->runs->isLarge(array_column($entries, 'id')));
            $runId = $this->write($entries, [
                'parent_id' => $parentId,
                'name' => $name,
                'active' => (int) ($active ?? (int) $row['active'] === 1),
                'copy_articles' => (int) $articles,
                'copy_manual_sorting' => (int) ($articles && $manualSorting),
                'status' => 'open',
                'background' => 1,
                'total' => \count($entries),
                'created_at' => self::now(),
            ]);
            $copyId = $this->copy($this->run($runId), ['position' => 1, 'source_id' => $id, 'source_parent_id' => 0]);
            $this->connection->update(self::TABLE, ['target_id' => $copyId], ['id' => $runId]);

            return [$copyId, $runId, $large];
        }));
        if (!$large) {
            try {
                while ($this->runStatus($runId) === 'open') {
                    $this->workStep($runId, 'open');
                }

                return ['id' => $copyId, 'runId' => null];
            } catch (ProblemException) {
                // Somebody else changes the tree, or the worker was faster: it finishes the copy
            }
        }

        return ['id' => $copyId, 'runId' => $runId];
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
        if (!ShopLock::acquire($this->connection, self::LOCK_PREFIX . $runId)) {
            throw new ProblemException(409, 'Conflict', 'Another process works on this run.', extensions: ['code' => 'busy']);
        }
        try {
            $run = $this->run($runId);
            if ($run['status'] !== 'open') {
                throw new ProblemException(409, 'Conflict', 'The run is finished.', extensions: ['code' => 'closed']);
            }

            return $this->step($run);
        } finally {
            ShopLock::release($this->connection, self::LOCK_PREFIX . $runId);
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
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);

        return $run !== false
            ? RunProgress::ofRow($run, min((int) $run['last_position'], (int) $run['total']), (int) $run['total'], $run['status'] !== 'open', ['categoryId' => (int) $run['target_id']])
            : null;
    }

    /**
     * The category and everything below it, parents first and in the order of the tree.
     *
     * @return list<array{id: int, parent: int, depth: int}>
     */
    private function branch(int $id): array
    {
        $entries = [['id' => $id, 'parent' => 0, 'depth' => 0]];
        $known = [$id => true];
        $level = [$id];
        for ($depth = 1; $level !== []; ++$depth) {
            $children = $this->connection->fetchAllAssociative('SELECT id, parent FROM s_categories WHERE parent IN (?) ORDER BY parent, position, description, id', [$level], [ArrayParameterType::INTEGER]);
            $level = [];
            foreach ($children as $child) {
                $childId = (int) $child['id'];
                if (!isset($known[$childId])) {
                    $known[$childId] = true;
                    $level[] = $childId;
                    $entries[] = ['id' => $childId, 'parent' => (int) $child['parent'], 'depth' => $depth];
                }
            }
        }

        return $entries;
    }

    /**
     * @param list<array{id: int, parent: int, depth: int}> $entries
     */
    private function assertPossible(int $parentId, string $name, array $entries): void
    {
        if ($this->connection->fetchOne('SELECT 1 FROM s_categories WHERE id = ?', [$parentId]) === false) {
            throw ProblemException::invalidFields([['field' => 'parentId', 'code' => 'not_found']]);
        }
        // Two categories with the same address: the second one would take over that of the first
        if ($this->connection->fetchOne('SELECT 1 FROM s_categories WHERE parent = ? AND description = ? LIMIT 1', [$parentId, $name]) !== false) {
            throw ProblemException::invalidFields([['field' => 'name', 'code' => 'taken']]);
        }
        // The new ids are not known yet: counted with one digit more than the highest id so far
        $digits = 1 + \strlen((string) ((int) $this->connection->fetchOne('SELECT MAX(id) FROM s_categories') + \count($entries)));
        $above = $parentId === CategoryWriter::ROOT ? '' : CategoryPaths::path([$parentId, ...$this->paths->ancestors($parentId)]);
        $depth = max([0, ...array_column($entries, 'depth')]);
        if (\strlen($above) + $depth * ($digits + 1) + 1 > CategoryPaths::MAX_PATH) {
            throw ProblemException::invalidFields([['field' => 'parentId', 'code' => 'too_deep']]);
        }
    }

    /**
     * @param list<array{id: int, parent: int, depth: int}>                                                                                                                   $entries
     * @param array{parent_id: int, name: string, active: int, copy_articles: int, copy_manual_sorting: int, status: string, background: int, total: int, created_at: string} $values
     */
    private function write(array $entries, array $values): int
    {
        $before = (new DateTimeImmutable('-' . self::KEEP_DAYS . ' days'))->format('Y-m-d H:i:s');
        $this->connection->executeStatement('DELETE e FROM ' . self::ENTRIES . ' e JOIN ' . self::TABLE . " r ON r.id = e.run_id WHERE r.status = 'done' AND r.finished_at < ?", [$before]);
        $this->connection->executeStatement('DELETE FROM ' . self::TABLE . " WHERE status = 'done' AND finished_at < ?", [$before]);
        $this->connection->insert(self::TABLE, $values);
        $runId = (int) $this->connection->lastInsertId();
        foreach (array_chunk($entries, self::CHUNK, true) as $chunk) {
            $rows = [];
            foreach ($chunk as $index => $entry) {
                $rows[] = '(' . implode(', ', [$runId, $index + 1, $entry['id'], $entry['parent']]) . ')';
            }
            $this->connection->executeStatement('INSERT INTO ' . self::ENTRIES . ' (run_id, position, source_id, source_parent_id) VALUES ' . implode(', ', $rows));
        }

        return $runId;
    }

    /**
     * Copies the next categories and renews the shop for them. "last_position" follows last, so that a step that was
     * aborted renews the shop again.
     *
     * @param array<string, mixed> $run
     */
    private function step(array $run): int
    {
        $entries = $this->connection->fetchAllAssociative(
            'SELECT position, source_id, source_parent_id, target_id FROM ' . self::ENTRIES . ' WHERE run_id = ? AND position > ? ORDER BY position LIMIT ' . self::STEP_CATEGORIES,
            [(int) $run['id'], (int) $run['last_position']]
        );
        $copies = [];
        foreach ($entries as $entry) {
            $copies[] = $entry['target_id'] !== null
                ? (int) $entry['target_id']
                : $this->lock->run(fn (): int => $this->connection->transactional(fn (): int => $this->copy($run, $entry)), CategoryLock::WORKER_SECONDS);
        }
        $copies = array_values(array_filter($copies));
        $this->runs->refresh($copies);
        if ((int) $run['copy_articles'] === 1 && $copies !== []) {
            $this->pages->indexAssigned($copies);
        }

        $values = $entries !== [] ? ['last_position' => max(array_map(static fn (array $entry): int => (int) $entry['position'], $entries))] : [];
        if (\count($entries) < self::STEP_CATEGORIES || $values['last_position'] >= (int) $run['total']) {
            $this->activate($run);
            $values += ['status' => 'done', 'background' => 0, 'finished_at' => self::now()];
        }
        $this->connection->update(self::TABLE, $values, ['id' => (int) $run['id']]);

        return \count($entries);
    }

    /**
     * Copies one category below the copy of its parent; to be called in the lock and in a transaction.
     *
     * @param array<string, mixed> $run
     * @param array<string, mixed> $entry
     *
     * @return int the copy, 0 if the original or the copy above it no longer exists
     */
    private function copy(array $run, array $entry): int
    {
        $sourceId = (int) $entry['source_id'];
        $top = (int) $entry['position'] === 1;
        $parentId = $top ? (int) $run['parent_id'] : (int) $this->connection->fetchOne(
            'SELECT target_id FROM ' . self::ENTRIES . ' WHERE run_id = ? AND source_id = ?',
            [(int) $run['id'], (int) $entry['source_parent_id']]
        );
        $copyId = 0;
        if ($this->details->row($sourceId) !== null && $this->connection->fetchOne('SELECT 1 FROM s_categories WHERE id = ?', [$parentId]) !== false) {
            $copyId = (int) $this->duplicator->duplicateCategory($sourceId, $parentId, false);
            $now = self::now();
            $this->connection->update('s_categories', ['added' => $now, 'changed' => $now] + ($top ? ['description' => (string) $run['name'], 'active' => 0] : []), ['id' => $copyId]);
            $this->copyTranslations($sourceId, $copyId, $top && $this->isRenamed($sourceId, (string) $run['name']));
            if ((int) $run['copy_articles'] === 1) {
                $this->connection->executeStatement('INSERT IGNORE INTO s_articles_categories (articleID, categoryID) SELECT articleID, ' . $copyId . ' FROM s_articles_categories WHERE categoryID = ' . $sourceId);
                $this->paths->repair($copyId);
            }
            if ((int) $run['copy_manual_sorting'] === 1) {
                $this->connection->executeStatement('INSERT IGNORE INTO s_categories_manual_sorting (category_id, product_id, position) SELECT ' . $copyId . ', product_id, position FROM s_categories_manual_sorting WHERE category_id = ' . $sourceId);
            }
        }
        $this->connection->update(self::ENTRIES, ['target_id' => $copyId], ['run_id' => (int) $run['id'], 'position' => (int) $entry['position']]);

        return $copyId;
    }

    private function isRenamed(int $sourceId, string $name): bool
    {
        return $name !== (string) $this->connection->fetchOne('SELECT description FROM s_categories WHERE id = ?', [$sourceId]);
    }

    /**
     * @param bool $renamed the translated names belong to the old name and are left out
     */
    private function copyTranslations(int $sourceId, int $copyId, bool $renamed): void
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT objecttype, objectdata, objectlanguage, dirty FROM s_core_translations WHERE objecttype IN (?) AND objectkey = ' . $sourceId,
            [['category', CategoryInput::ATTRIBUTE_TABLE]],
            [ArrayParameterType::STRING]
        );
        foreach ($rows as $row) {
            if ($renamed && $row['objecttype'] === 'category') {
                $data = @unserialize((string) $row['objectdata'], ['allowed_classes' => false]);
                if (!\is_array($data)) {
                    continue;
                }
                unset($data['description']);
                if ($data === []) {
                    continue;
                }
                $row['objectdata'] = serialize($data);
            }
            $this->connection->insert('s_core_translations', [
                'objecttype' => (string) $row['objecttype'],
                'objectdata' => (string) $row['objectdata'],
                'objectkey' => $copyId,
                'objectlanguage' => (string) $row['objectlanguage'],
                'dirty' => $row['dirty'] !== null ? (int) $row['dirty'] : null,
            ]);
        }
    }

    /**
     * Everything is there: the copy gets the state chosen, and the categories above show its articles.
     *
     * @param array<string, mixed> $run
     */
    private function activate(array $run): void
    {
        $copyId = (int) $run['target_id'];
        if ((int) $run['active'] === 1) {
            $this->connection->update('s_categories', ['active' => 1], ['id' => $copyId]);
            $this->runs->refresh([$copyId]);
        }
        $this->pages->categories($copyId);
    }

    /**
     * @return array<string, mixed>
     */
    private function run(int $runId): array
    {
        return $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$runId])
            ?: throw new ProblemException(409, 'Conflict', 'The run no longer exists.', extensions: ['code' => 'closed']);
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
