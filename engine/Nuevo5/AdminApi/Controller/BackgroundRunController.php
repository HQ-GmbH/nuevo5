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

namespace Nuevo5\AdminApi\Controller;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * State of the background processing of the runs ({@see BackgroundRuns}): when the cron job or the console worker
 * last worked and whether runs wait without a worker. The backend shows a hint instead of a run that seems to hang.
 */
final class BackgroundRunController
{
    public function __construct(private readonly BackgroundRuns $runs)
    {
    }

    /**
     * @return array{lastStartedAt: ?string, lastFinishedAt: ?string, via: ?string, pending: int, stale: bool, staleSeconds: int}
     */
    #[AdminRoute(path: '/background-runs/status', methods: ['GET'], name: 'background_runs.status', acl: 'authenticated')]
    public function status(Request $request, AdminApiContext $context): array
    {
        return $this->runs->status() + ['staleSeconds' => BackgroundRuns::STALE_SECONDS];
    }
}
