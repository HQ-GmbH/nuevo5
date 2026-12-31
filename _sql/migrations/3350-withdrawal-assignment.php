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
 * Withdrawals without a matching order (s_nuevo5_withdrawal.order_id is null) can be assigned to an order by hand: when and
 * by whom. What the consumer entered stays as it is. Automatically matched withdrawals have no such date.
 */
class Migrations_Migration3350 extends AbstractMigration
{
    public function up($modus)
    {
        foreach (['assigned_at' => 'DATETIME NULL DEFAULT NULL', 'assigned_by' => 'VARCHAR(255) NULL DEFAULT NULL'] as $name => $type) {
            $exists = $this->connection->query('SHOW COLUMNS FROM `s_nuevo5_withdrawal` LIKE ' . $this->connection->quote($name));
            if ($exists === false || $exists->fetch() === false) {
                $this->addSql(sprintf('ALTER TABLE `s_nuevo5_withdrawal` ADD COLUMN `%s` %s', $name, $type));
            }
        }
    }
}
