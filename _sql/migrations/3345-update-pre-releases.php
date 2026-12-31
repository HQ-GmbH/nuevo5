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
 * Updates from the backend: choice of pre-releases (off for every shop) and, for their address, the description that
 * was found, the highest version and the newest description seen so far (docs/backend/software-updates.md).
 */
class Migrations_Migration3345 extends AbstractMigration
{
    public function up($modus)
    {
        $exists = (int) $this->connection->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_update_settings' AND COLUMN_NAME = 'pre_releases'"
        )->fetchColumn();
        if ($exists === 0) {
            $this->addSql(<<<'SQL'
ALTER TABLE `s_nuevo5_update_settings`
  ADD COLUMN `pre_releases` tinyint(1) unsigned NOT NULL DEFAULT 0 AFTER `daily_search`,
  ADD COLUMN `pre_manifest` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `pre_highest_version` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `pre_highest_created` datetime DEFAULT NULL
SQL);
        }
    }
}
