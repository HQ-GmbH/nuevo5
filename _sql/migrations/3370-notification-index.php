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
 * Index for the tile "Demand" on the start page of the new backend (docs/backend/dashboard.md): registrations that still
 * wait, counted per article number. Without it every call of the start page would read the whole table.
 */
class Migrations_Migration3370 extends AbstractMigration
{
    public const INDEX = 'nuevo5_waiting';

    public function up($modus)
    {
        $exists = $this->connection->query(sprintf("SHOW INDEX FROM `s_articles_notification` WHERE Key_name = '%s'", self::INDEX));
        if ($exists === false || $exists->fetch() === false) {
            $this->addSql(sprintf('ALTER TABLE `s_articles_notification` ADD INDEX `%s` (`send`, `ordernumber`)', self::INDEX));
        }
    }
}
