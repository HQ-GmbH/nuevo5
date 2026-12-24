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

namespace Nuevo5\AdminApi\Runs;

use Nuevo5\PluginSdk\PluginApi;

/**
 * A kind of run with its own run table instead of s_nuevo5_article_mass_edit_runs (e.g. the DATEV export,
 * s_nuevo5_datev_runs). The background worker asks the handler for its waiting runs, their status and to take a run
 * out of the background, instead of reading the common table.
 */
#[PluginApi]
interface OwnTableRunHandler extends BackgroundRunHandler
{
    /**
     * Runs handed to the background with work to do (status in {@see self::workingStatuses()}), oldest first.
     *
     * @return list<array{id: int, status: string}>
     */
    public function pendingRuns(int $limit): array;

    /**
     * Number of runs handed to the background with work to do.
     */
    public function pendingCount(): int;

    /**
     * Current status of the run, null if it no longer exists.
     */
    public function runStatus(int $runId): ?string;

    /**
     * Takes the run out of the background with the reason (shown in the backend).
     */
    public function stopRun(int $runId, string $reason): void;
}
