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

namespace Nuevo5\Components\Cron;

use Enlight_Components_Cron_Job;

/**
 * Cron adapter that notes which process works on a job, so that a run whose process ended without finishing can be
 * told from one that is still working (docs/backend/system-info.md). Notes must never keep a job from running:
 * implementations do not throw.
 */
interface RunTracking
{
    /**
     * Called after the start of the job was stored.
     */
    public function runStarted(Enlight_Components_Cron_Job $job): void;

    /**
     * Called in every case after the job, also after an error.
     */
    public function runEnded(Enlight_Components_Cron_Job $job): void;
}
