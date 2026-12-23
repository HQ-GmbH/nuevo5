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
 * Shopping worlds, free areas filled with articles (Nuevo5\Components\Emotion\AutofillConfig): settings as JSON in the
 * row of the shopping world, so that copying and deleting include them. NULL: off, as for all existing worlds.
 */
class Migrations_Migration3230 extends AbstractMigration
{
    public function up($modus)
    {
        $exists = (int) $this->connection->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_emotion' AND COLUMN_NAME = 'autofill'"
        )->fetchColumn();
        if ($exists === 0) {
            $this->addSql('ALTER TABLE `s_emotion` ADD COLUMN `autofill` MEDIUMTEXT NULL DEFAULT NULL');
        }
    }
}
