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

/**
 * The work of one kind of maintenance run (tag "nuevo5.maintenance_task"). {@see MaintenanceRuns} keeps the progress,
 * so a task only says which stages there are and works on one batch of a stage.
 */
interface MaintenanceTask
{
    public function supports(string $kind): bool;

    /**
     * Plan of the run, made in its first step.
     *
     * @return list<MaintenanceStage>
     */
    public function stages(MaintenanceJob $job): array;

    /**
     * One batch of a stage, a few seconds at most if possible. Can be repeated without harm: after an abort the same
     * position is worked on again.
     *
     * @param int $position 0 at the beginning of the stage, then what the batch before returned
     *
     * @throws \Nuevo5\AdminApi\Http\ProblemException 409 with code "busy": try again later; with another code: the run
     *                                                stops with this reason and can be continued
     */
    public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep;
}
