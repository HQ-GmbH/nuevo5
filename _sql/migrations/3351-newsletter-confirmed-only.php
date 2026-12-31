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
 * Newsletters can leave out addresses without a confirmed subscription (double opt-in). Existing newsletters stay as they
 * are (0). For new ones the database sets 1, whoever creates them: new backend, Ext JS backend or a plugin. The model
 * Shopware\Models\Newsletter\Newsletter does not know the column on purpose, so saving there cannot overwrite it.
 */
class Migrations_Migration3351 extends AbstractMigration
{
    public function up($modus)
    {
        $exists = $this->connection->query("SHOW COLUMNS FROM `s_campaigns_mailings` LIKE 'nuevo5_confirmed_only'");
        if ($exists === false || $exists->fetch() === false) {
            $this->addSql('ALTER TABLE `s_campaigns_mailings` ADD COLUMN `nuevo5_confirmed_only` TINYINT(1) NOT NULL DEFAULT 0');
        }
        $this->addSql('ALTER TABLE `s_campaigns_mailings` ALTER COLUMN `nuevo5_confirmed_only` SET DEFAULT 1');
    }
}
