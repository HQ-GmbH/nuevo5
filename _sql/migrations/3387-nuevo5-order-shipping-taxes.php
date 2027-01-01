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
 * Shipping costs of an order per tax rate (Nuevo5\Components\Order\ShippingTaxStore): calculated once and only read
 * afterwards. Orders from before get no lines; for them nothing changes. Repeating the migration changes nothing.
 */
class Migrations_Migration3387 extends AbstractMigration
{
    public function up($modus)
    {
        // Without a foreign key: s_order is emptied with TRUNCATE by many scripts. The lines count only as long as they
        // belong to the shipping costs of the order
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_order_shipping_taxes` (
  `order_id` int(11) NOT NULL,
  `tax_rate` decimal(10,2) NOT NULL,
  `gross` decimal(20,2) NOT NULL,
  `net` decimal(20,2) NOT NULL,
  `tax` decimal(20,2) NOT NULL,
  `follows_products` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`order_id`, `tax_rate`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
