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

use PDO;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Components\Migrations\Manager;

/**
 * Brings the tables of _sql/install/latest.sql to the current state. The migrations run in every new shop instead of
 * being part of a finished dump: some choose values of their own for each shop, and they fit MySQL and MariaDB.
 */
class DatabaseMigrations
{
    public function __construct(private readonly PDO $connection, private readonly Manager $manager)
    {
    }

    public function count(): int
    {
        return \count($this->manager->getMigrationsForVersion($this->manager->getCurrentVersion()));
    }

    /**
     * @param float|null    $seconds  null: all, otherwise stops after the migration with which the time is over
     * @param callable|null $progress called after each migration
     *
     * @return int number of migrations that ran
     */
    public function run(?float $seconds = null, ?callable $progress = null): int
    {
        // Like sw:database:setup, which runs them in the tests
        $this->connection->exec('SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO"');
        $this->connection->exec('SET FOREIGN_KEY_CHECKS = 0');
        $until = $seconds !== null ? microtime(true) + $seconds : null;
        $done = 0;
        foreach ($this->manager->getMigrationsForVersion($this->manager->getCurrentVersion()) as $migration) {
            $this->manager->apply($migration, AbstractMigration::MODUS_INSTALL);
            ++$done;
            if ($progress !== null) {
                $progress();
            }
            if ($until !== null && microtime(true) >= $until) {
                break;
            }
        }

        return $done;
    }
}
