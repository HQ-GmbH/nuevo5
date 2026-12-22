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
 * Indexes for the reports of the new backend (docs/backend/reports.md): search terms, article views and referring websites
 * of a period. Without them every report would read the whole tables.
 */
class Migrations_Migration3223 extends AbstractMigration
{
    /**
     * Table, name of the index, columns
     */
    private const INDEXES = [
        ['s_statistics_search', 'nuevo5_datum', '`datum`'],
        ['s_statistics_article_impression', 'nuevo5_date', '`date`'],
        ['s_statistics_referer', 'nuevo5_datum', '`datum`'],
    ];

    public function up($modus)
    {
        foreach (self::INDEXES as [$table, $name, $columns]) {
            $exists = $this->connection->query(sprintf('SHOW INDEX FROM `%s` WHERE Key_name = %s', $table, $this->connection->quote($name)));
            if ($exists === false || $exists->fetch() === false) {
                $this->addSql(sprintf('ALTER TABLE `%s` ADD INDEX `%s` (%s)', $table, $name, $columns));
            }
        }
    }
}
