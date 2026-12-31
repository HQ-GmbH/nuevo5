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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\OwnedRunProgress;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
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

    /**
     * Progress of one run in the same form for all kinds. The right depends on the kind; some runs are only there for the
     * one who started them.
     *
     * @return array{type: string, id: int, status: string, done: int, total: int|null, background: bool, backgroundError: string|null, finished: bool, result: object|null, startedAt: string|null, finishedAt: string|null}
     */
    #[AdminRoute(path: '/background-runs/{type}/{id}', methods: ['GET'], name: 'background_runs.get', acl: AdminRoute::ACL_AUTHENTICATED, requirements: ['type' => '[a-z][a-z0-9_-]{0,19}', 'id' => '\d+'])]
    public function detail(Request $request, AdminApiContext $context): array
    {
        $type = (string) $request->attributes->get('type');
        $provider = $this->runs->progressProvider($type) ?? throw ProblemException::notFound('Unknown kind of run.');
        RegisteredRights::validate(sprintf('The run "%s"', $type), $provider->runRights(), false);
        RegisteredRights::assert($context, $provider->runRights());
        $id = (int) $request->attributes->get('id');
        if ($provider instanceof OwnedRunProgress && !$provider->isOwnRun($id, $context)) {
            throw ProblemException::notFound('Unknown run.');
        }

        return ($provider->runProgress($id) ?? throw ProblemException::notFound('Unknown run.'))->toArray($type, $id);
    }
}
