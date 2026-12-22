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

/**
 * Additional interface of a {@see BackgroundRunHandler}: the run is available at GET /v1/background-runs/{type}/{id}.
 * Handlers without it keep only the routes of their module.
 */
interface RunProgressProvider
{
    /**
     * Who may see the progress: pairs of resource and privilege, one is enough. Never empty.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function runRights(): array;

    /**
     * Progress of a run of this kind, null if it does not exist.
     */
    public function runProgress(int $runId): ?RunProgress;
}
