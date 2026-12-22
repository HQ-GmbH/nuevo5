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

namespace Nuevo5\AdminApi\Maintenance;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Category\CategoryLock;
use Nuevo5\AdminApi\Category\CategoryPaths;

/**
 * Repairs the categories (see {@see CategoryCheck}): deletes the assignments that were shown before, option "maxId",
 * and rebuilds paths and shown articles category by category. The listings stay filled all the time; the classic
 * module empties the whole index first.
 */
class CategoryRepairTask implements MaintenanceTask, MaintenanceCleanup
{
    private const ORPHANS = 'orphans';
    private const INDEX = 'index';
    private const CATEGORY = 'category';
    private const REFRESH = 'refresh';

    private const DELETE_BATCH = 1000;
    private const CATEGORY_BATCH = 10;

    public function __construct(
        private readonly Connection $connection,
        private readonly CategoryCheck $check,
        private readonly CategoryPaths $paths,
        private readonly CategoryLock $lock,
        private readonly CacheCleaner $caches,
    ) {
    }

    public function supports(string $kind): bool
    {
        return $kind === MaintenanceKind::CATEGORIES;
    }

    public function stages(MaintenanceJob $job): array
    {
        $stages = [];
        $orphans = $this->check->orphans(self::maxId($job));
        if ($orphans > 0) {
            $stages[] = new MaintenanceStage(self::ORPHANS, $orphans);
        }
        // Always: deleted assignments leave further entries
        $stages[] = new MaintenanceStage(self::INDEX, max(1, $this->check->superfluous()));
        $stages[] = new MaintenanceStage(self::CATEGORY, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_categories WHERE parent IS NOT NULL'));
        $stages[] = new MaintenanceStage(self::REFRESH, 1);

        return $stages;
    }

    public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
    {
        return match ($stage->name) {
            self::ORPHANS => $this->delete('s_articles_categories', fn (): array => $this->check->orphanIds(self::maxId($job), self::DELETE_BATCH), true),
            self::INDEX => $this->delete('s_articles_categories_ro', fn (): array => $this->check->superfluousIds(self::DELETE_BATCH), false),
            self::CATEGORY => $this->categories($position),
            default => $this->refresh(),
        };
    }

    public function cleanUp(): void
    {
        $this->caches->clear([CacheCleaner::HTTP]);
    }

    /**
     * @param callable(): list<int> $find
     * @param bool                  $report whether the number is shown; entries of the index are no data of the user
     */
    private function delete(string $table, callable $find, bool $report): MaintenanceStep
    {
        $count = $this->lock->run(function () use ($table, $find): int {
            $ids = $find();
            $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]);

            return \count($ids);
        }, CategoryLock::WORKER_SECONDS);

        return new MaintenanceStep(0, $count, $count < self::DELETE_BATCH, removed: $report ? $count : 0);
    }

    private function categories(int $after): MaintenanceStep
    {
        $ids = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM s_categories WHERE parent IS NOT NULL AND id > ? ORDER BY id LIMIT ' . self::CATEGORY_BATCH,
            [$after]
        ));
        foreach ($ids as $id) {
            $this->lock->run(fn () => $this->paths->repair($id), CategoryLock::WORKER_SECONDS);
        }

        return new MaintenanceStep($ids !== [] ? max($ids) : $after, \count($ids), \count($ids) < self::CATEGORY_BATCH);
    }

    private function refresh(): MaintenanceStep
    {
        PageCache::clear($this->caches);

        return MaintenanceStep::complete();
    }

    /**
     * Assignments created after the confirmation are not touched.
     */
    private static function maxId(MaintenanceJob $job): int
    {
        return is_numeric($job->options['maxId'] ?? null) ? (int) $job->options['maxId'] : 0;
    }
}
