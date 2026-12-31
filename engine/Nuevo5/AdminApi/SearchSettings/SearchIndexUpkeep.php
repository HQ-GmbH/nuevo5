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

namespace Nuevo5\AdminApi\SearchSettings;

use Closure;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchIndexer;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchIndexerInterface;

/**
 * Keeps the search index up to date in the background if it is set to "at once": reads changed articles again, e.g.
 * after an import, and rebuilds the index when it is due, so that no visitor waits for it. There are no runs to show;
 * the only one always has the id 0 and exists while there is something to do.
 */
final class SearchIndexUpkeep implements OwnTableRunHandler
{
    private const CHANGES = 'changes';
    private const REBUILD = 'rebuild';

    private const STEP_SECONDS = 5.0;

    /**
     * @param Closure(): SearchIndexerInterface $indexer
     * @param bool                              $searchServer the shop searches with Elasticsearch or OpenSearch
     */
    public function __construct(private readonly Closure $indexer, private readonly bool $searchServer)
    {
    }

    public function runType(): string
    {
        return 'search_upkeep';
    }

    public function workingStatuses(): array
    {
        return [self::CHANGES, self::REBUILD];
    }

    public function workStep(int $runId, string $status): int
    {
        $indexer = $this->indexer();
        if ($indexer === null) {
            return 0;
        }
        if ($status === self::REBUILD) {
            return $indexer->buildIfDue() ? 1 : 0;
        }

        return $indexer->refreshChanges(self::STEP_SECONDS);
    }

    public function pendingRuns(int $limit): array
    {
        $status = $this->runStatus(0);

        return $status !== null ? [['id' => 0, 'status' => $status]] : [];
    }

    /**
     * Nobody has to be told that nothing works in the background: the next search does this work itself.
     */
    public function pendingCount(): int
    {
        return 0;
    }

    public function runStatus(int $runId): ?string
    {
        $indexer = $this->indexer();
        if ($indexer === null) {
            return null;
        }

        return $indexer->isDue() ? self::REBUILD : ($indexer->hasChanges() ? self::CHANGES : null);
    }

    /**
     * Tried again with the next call of the worker.
     */
    public function stopRun(int $runId, string $reason): void
    {
    }

    private function indexer(): ?SearchIndexer
    {
        // A plugin may replace the service
        $indexer = $this->searchServer ? null : ($this->indexer)();

        return $indexer instanceof SearchIndexer && $indexer->isLive() ? $indexer : null;
    }
}
