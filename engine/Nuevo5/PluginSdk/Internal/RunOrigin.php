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

namespace Nuevo5\PluginSdk\Internal;

use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\Event\ChangeOriginInfo;
use Nuevo5\PluginSdk\Event\ChangeOriginKind;

/**
 * Changes of the article imports and mass changes in the background are those of whoever started the run. These runs
 * do not sign in as that user ({@see \Nuevo5\AdminApi\Runs\RunUsers} does), they only keep the id and the name.
 */
final class RunOrigin
{
    /**
     * Name kept by the commands
     */
    private const CONSOLE = 'Konsole';

    public function __construct(
        private readonly OriginStack $origins,
        private readonly ChangeCollector $collector,
        private readonly Connection $connection,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function during(int $runId, callable $work): mixed
    {
        if (!$this->collector->isActive()) {
            return $work();
        }
        $run = $this->connection->fetchAssociative(
            'SELECT r.user_id, r.user_name, u.username FROM s_nuevo5_article_mass_edit_runs r LEFT JOIN s_core_auth u ON u.id = r.user_id WHERE r.id = ?',
            [$runId]
        );

        return $this->origins->during($run !== false ? self::of($run) : null, $work);
    }

    /**
     * @param array<string, mixed> $run
     */
    private static function of(array $run): ?ChangeOriginInfo
    {
        $name = (string) $run['user_name'];
        if ($run['user_id'] !== null) {
            return new ChangeOriginInfo(ChangeOriginKind::User, (string) ($run['username'] ?? $name));
        }

        // The run keeps the name of an access token, but not its id
        return $name === '' || $name === self::CONSOLE ? null : new ChangeOriginInfo(ChangeOriginKind::Token, $name);
    }
}
