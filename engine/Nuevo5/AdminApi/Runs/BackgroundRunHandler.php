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
 * A kind of run in the run tables (s_nuevo5_article_mass_edit_runs with "type", s_nuevo5_article_mass_edit_items)
 * that the background worker ({@see BackgroundRuns}) continues: mass editing, import and export of articles; further
 * kinds (e.g. the DATEV export) add a service with this interface and the tag "nuevo5.background_run_handler".
 *
 * A run is continued while its column "background" is 1 and its status is one of {@see self::workingStatuses()}.
 * Each call of {@see self::workStep()} works on a limited number of rows and must take the lock of the run itself
 * (as for a request), so that the browser, the console and the worker never work on a run at the same time. A run
 * leaves the working statuses when it is finished (or waits for a decision, like a checked import).
 */
#[PluginApi]
interface BackgroundRunHandler
{
    /**
     * Value of the column "type" of the runs of this kind, at most 20 characters.
     */
    public function runType(): string;

    /**
     * Statuses in which a run has work to do.
     *
     * @return list<string>
     */
    public function workingStatuses(): array;

    /**
     * Works one step on the run in the given status (one of {@see self::workingStatuses()}).
     *
     * @throws \Nuevo5\AdminApi\Http\ProblemException 409 with code "busy" if the run is locked by another request,
     *                                                409 with another code if the run cannot be continued
     *
     * @return int rows worked on
     */
    public function workStep(int $runId, string $status): int;
}
