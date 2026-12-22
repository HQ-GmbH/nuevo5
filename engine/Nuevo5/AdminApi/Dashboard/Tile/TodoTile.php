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

namespace Nuevo5\AdminApi\Dashboard\Tile;

use Nuevo5\AdminApi\Dashboard\DashboardRegistry;
use Nuevo5\AdminApi\Dashboard\DashboardTask;
use Nuevo5\AdminApi\Dashboard\QueryTimeLimit;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tile "Zu erledigen": the tasks the user has a right for. A task that fails or takes too long is reported as failed, the
 * others are shown.
 *
 * Not registered with the tag of the tiles: it needs the registry, which knows this tile by its name.
 */
class TodoTile
{
    public const NAME = 'todo';

    /**
     * Limit of each task and of all together
     */
    private const TASK_MILLISECONDS = 2000;
    private const TOTAL_MILLISECONDS = 5000;

    public function __construct(
        private readonly DashboardRegistry $registry,
        private readonly QueryTimeLimit $limit,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function info(): TileInfo
    {
        return new TileInfo(position: 10, wide: true);
    }

    public function isAllowed(AdminApiContext $context): bool
    {
        return $this->tasks($context) !== [];
    }

    /**
     * @return array{tasks: list<array{name: string, plugin: string|null, failed: bool, count: int, details: object, label: string|null, hint: string|null, action: string|null, link: array<string, mixed>|null}>}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        $start = hrtime(true);
        $tasks = [];
        foreach ($this->tasks($context) as $name => $task) {
            $result = null;
            if (hrtime(true) - $start < self::TOTAL_MILLISECONDS * 1_000_000) {
                try {
                    $result = $this->limit->run(self::TASK_MILLISECONDS, static fn () => $task->load($context, $language));
                } catch (Throwable $exception) {
                    $this->logger->error('Start page: the task "' . $name . '" could not be read.', ['exception' => $exception]);
                }
            }
            $tasks[] = [
                'name' => $name,
                'plugin' => DashboardRegistry::plugin($task),
                'failed' => $result === null,
                'count' => max(0, $result->count ?? 0),
                'details' => (object) ($result->details ?? []),
                'label' => $result?->label,
                'hint' => $result?->hint,
                'action' => $result?->action,
                'link' => $result?->link?->toArray(),
            ];
        }

        return ['tasks' => $tasks];
    }

    /**
     * @return array<string, DashboardTask>
     */
    private function tasks(AdminApiContext $context): array
    {
        return array_filter($this->registry->tasks(), static fn (DashboardTask $task): bool => RegisteredRights::isAllowed($context, $task->rights()));
    }
}
