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
 * What a maintenance run has noted for its result, as a JSON list: the removal of the demo data says what it has left and
 * why (docs/backend/setup-checklist.md). NULL: nothing. No personal data.
 *
 * s_nuevo5_demo_records: the records the demo data have created, with a fingerprint of their values. The removal deletes
 * only these, and only unchanged ones. Repeating the migration changes nothing.
 */
class Migrations_Migration3348 extends AbstractMigration
{
    public function up($modus)
    {
        $exists = (int) $this->connection->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_maintenance_runs' AND COLUMN_NAME = 'notes'"
        )->fetchColumn();
        if ($exists === 0) {
            $this->addSql('ALTER TABLE `s_nuevo5_maintenance_runs` ADD `notes` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `failed_shops`');
        }
        $this->addSql(
            'CREATE TABLE IF NOT EXISTS `s_nuevo5_demo_records` (
                `record_table` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                `record_id` int(11) unsigned NOT NULL,
                `fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                PRIMARY KEY (`record_table`, `record_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
}
