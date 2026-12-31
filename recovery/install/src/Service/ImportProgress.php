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

namespace Shopware\Recovery\Install\Service;

use Shopware\Recovery\Install\Struct\DatabaseConnectionInformation;

/**
 * How far the installation in the browser has filled its database. The installer never replaces a shop: tables may only
 * be there if this very installation created them. The state is therefore kept in the session, not in the database.
 */
final class ImportProgress
{
    public const DATABASE = 'importDatabase';
    public const MIGRATIONS = 'applyMigrations';
    public const SNIPPETS = 'importSnippets';
    public const DONE = 'done';

    /**
     * In this order; the names are those of the requests that do the work.
     */
    public const STEPS = [self::DATABASE, self::MIGRATIONS, self::SNIPPETS, self::DONE];

    private const KEY = 'importProgress';

    /**
     * @param array<string, mixed> $session
     */
    public function __construct(private array &$session)
    {
    }

    /**
     * The step to go on with, null if the database contains a shop that is not from this installation.
     */
    public function next(DatabaseConnectionInformation $connection, DatabaseService $database): ?string
    {
        $own = $this->ownStep($connection);
        if ($own === null || $own === self::DATABASE) {
            // Nothing or only the first step, which can start again: it creates its tables anew
            return $own !== null || !$database->containsShopTables() ? self::DATABASE : null;
        }

        return $own;
    }

    /**
     * Called before a request changes the database.
     */
    public function start(string $step, bool $fromBeginning, DatabaseConnectionInformation $connection, DatabaseService $database): bool
    {
        if ($step !== self::DATABASE || !$fromBeginning) {
            return $this->ownStep($connection) === $step;
        }
        if ($this->next($connection, $database) !== self::DATABASE) {
            return false;
        }
        $this->session[self::KEY] = ['database' => self::identify($connection), 'step' => self::DATABASE];

        return true;
    }

    public function finish(string $step): void
    {
        $this->session[self::KEY]['step'] = self::STEPS[(int) array_search($step, self::STEPS, true) + 1];
    }

    public function isDone(?DatabaseConnectionInformation $connection): bool
    {
        return $connection !== null && $this->ownStep($connection) === self::DONE;
    }

    private function ownStep(DatabaseConnectionInformation $connection): ?string
    {
        $progress = $this->session[self::KEY] ?? null;

        return \is_array($progress) && $progress['database'] === self::identify($connection) ? $progress['step'] : null;
    }

    private static function identify(DatabaseConnectionInformation $connection): string
    {
        return implode('|', [$connection->hostname, $connection->port, $connection->socket, $connection->databaseName]);
    }
}
