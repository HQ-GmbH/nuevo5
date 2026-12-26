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
 * Room for encrypted secrets of webhooks (docs/handbuch/gespeicherte-kennwoerter.md). The values stay as they are: the
 * updater or nuevo5:secrets:encrypt converts them once the key exists. Repeating the migration changes nothing.
 */
class Migrations_Migration3250 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
ALTER TABLE `s_nuevo5_webhook`
  MODIFY COLUMN `secret` varchar(255) COLLATE utf8mb4_bin NOT NULL,
  MODIFY COLUMN `previous_secret` varchar(255) COLLATE utf8mb4_bin DEFAULT NULL
SQL);
    }
}
