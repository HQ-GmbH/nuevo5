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
 * Date printed on a document (docs/backend/documents.md): it can be chosen when a document is created, while
 * s_order_documents always has the time of the creation. The DATEV export points out documents where the two differ.
 *
 * Documents created before stay without it; nothing is made up for them.
 */
class Migrations_Migration3397 extends AbstractMigration
{
    public function up($modus)
    {
        $columns = $this->connection->query(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_nuevo5_documents'"
        )->fetchAll(PDO::FETCH_COLUMN);
        if (!\in_array('printed_date', $columns, true)) {
            $this->addSql('ALTER TABLE `s_nuevo5_documents` ADD COLUMN `printed_date` date DEFAULT NULL');
        }
    }
}
