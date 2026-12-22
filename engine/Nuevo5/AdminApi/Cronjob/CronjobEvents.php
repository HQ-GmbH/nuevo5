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

namespace Nuevo5\AdminApi\Cronjob;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;

/**
 * Which cron job events the shop and the active plugins handle. A job without a handler runs without doing anything.
 */
class CronjobEvents
{
    private const NOT_A_JOB = '/^shopware_cronjob_(?:finished|error)(?:_|$)/i';

    public function __construct(
        private readonly Connection $connection,
        private readonly Enlight_Event_EventManager $events,
    ) {
    }

    public function isHandled(string $action): bool
    {
        return isset($this->known()[strtolower(CronjobRepository::event($action))]);
    }

    /**
     * @return array<string, array{event: string, plugin: string|null}> by lower case name
     */
    public function known(): array
    {
        $known = [];
        // Plugins with a Bootstrap class store their events in the database, all others register them in the container
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.subscribe, p.label FROM s_core_subscribes s INNER JOIN s_core_plugins p ON p.id = s.pluginID AND p.active = 1 WHERE s.subscribe LIKE ? ORDER BY s.subscribe',
            [addcslashes(CronjobRepository::EVENT_PREFIX, '_') . '%']
        );
        foreach ($rows as $row) {
            $known[strtolower((string) $row['subscribe'])] = ['event' => (string) $row['subscribe'], 'plugin' => (string) $row['label']];
        }
        // Only the names: some listener services cannot be created during a request of the Admin API
        foreach ($this->events->getEventNames() as $key => $event) {
            if (stripos($event, CronjobRepository::EVENT_PREFIX) === 0) {
                // The cron manager looks for the prefix in this spelling, the name may come in lower case
                $known[$key] ??= ['event' => CronjobRepository::EVENT_PREFIX . substr($event, \strlen(CronjobRepository::EVENT_PREFIX)), 'plugin' => null];
            }
        }

        return array_filter($known, static fn (string $event): bool => preg_match(self::NOT_A_JOB, $event) !== 1, ARRAY_FILTER_USE_KEY);
    }
}
