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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Cron jobs of the system check (docs/backend/system-check.md): "Nuevo5CronWatch" looks after the other cron jobs every
 * 15 minutes, "Nuevo5SystemChecks" runs the checks every night.
 */
class Migrations_Migration3210 extends AbstractMigration
{
    public function up($modus)
    {
        foreach ([
            ['Watching the cron jobs', 'Nuevo5CronWatch', 'NOW()', 900],
            ['System check', 'Nuevo5SystemChecks', "DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 1 DAY), INTERVAL '3:30' HOUR_MINUTE)", 86400],
        ] as [$name, $action, $next, $interval]) {
            $this->addSql(sprintf(
                <<<'SQL'
INSERT INTO `s_crontab` (`name`, `action`, `elementID`, `data`, `next`, `start`, `interval`, `active`, `disable_on_error`, `end`, `inform_template`, `inform_mail`, `pluginID`)
SELECT %1$s, %2$s, NULL, '', %3$s, NULL, %4$d, 1, 0, NOW(), '', '', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `s_crontab` WHERE `action` = %2$s)
SQL,
                $this->connection->quote($name),
                $this->connection->quote($action),
                $next,
                $interval
            ));
        }
    }
}
