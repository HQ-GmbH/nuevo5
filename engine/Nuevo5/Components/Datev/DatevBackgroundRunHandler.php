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

namespace Nuevo5\Components\Datev;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;

/**
 * DATEV runs in the common background processing (decision of 20.12.2026, "Der Export muss im Hintergrund laufen"):
 * the worker ({@see \Nuevo5\AdminApi\Runs\BackgroundRuns}, cron job and "nuevo5:runs:work") continues every run of
 * s_nuevo5_datev_runs with background = 1 and status "open" by {@see DatevRuns::step()} with 100 documents per step.
 * A run the browser or the console works on at the moment is skipped ("busy"), a closed run is finished; any other
 * refusal takes the run out of the background with the reason in "background_error".
 */
final class DatevBackgroundRunHandler implements OwnTableRunHandler, RunProgressProvider
{
    public const TYPE = 'datev';

    public const STEP = 100;

    public function __construct(private readonly Connection $connection, private readonly DatevRuns $runs)
    {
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
        try {
            return $this->runs->step($runId, self::STEP);
        } catch (DatevException $exception) {
            if ($exception->reason === 'closed') {
                return 0;
            }
            throw new ProblemException(409, 'Conflict', $exception->getMessage(), 'about:blank', [], null, ['code' => $exception->reason]);
        }
    }

    public function runRights(): array
    {
        return [['datev', 'read']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . DatevRuns::RUNS . ' WHERE id = ?', [$runId]);
        if ($run === false) {
            return null;
        }

        return RunProgress::ofRow($run, (int) $run['processed'], (int) $run['total'], !\in_array($run['status'], $this->workingStatuses(), true));
    }

    public function pendingRuns(int $limit): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'status' => (string) $row['status']],
            $this->connection->fetchAllAssociative(
                'SELECT id, status FROM ' . DatevRuns::RUNS . " WHERE background = 1 AND status = 'open' ORDER BY id LIMIT " . max(1, $limit)
            )
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . DatevRuns::RUNS . " WHERE background = 1 AND status = 'open'");
    }

    public function runStatus(int $runId): ?string
    {
        $status = $this->connection->fetchOne('SELECT status FROM ' . DatevRuns::RUNS . ' WHERE id = ?', [$runId]);

        return \is_string($status) ? $status : null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->connection->update(DatevRuns::RUNS, ['background' => 0, 'background_error' => $reason], ['id' => $runId]);
    }
}
