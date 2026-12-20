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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * DATEV export in the background processing (decision of 20.12.2026): runs are continued by the common background
 * worker (Nuevo5\AdminApi\Runs\BackgroundRuns, cron job "Nuevo5BackgroundRuns", console "nuevo5:runs:work") while
 * "background" is 1 and their status is "open"; "background_error" keeps why the worker stopped a run. Runs created
 * before this migration stay with the browser (background = 0).
 */
class Migrations_Migration3193 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
ALTER TABLE `s_nuevo5_datev_runs`
  ADD COLUMN `background` tinyint(1) NOT NULL DEFAULT 0 AFTER `export_id`,
  ADD COLUMN `background_error` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `background`,
  ADD KEY `background_status` (`background`, `status`)
SQL);
    }
}
