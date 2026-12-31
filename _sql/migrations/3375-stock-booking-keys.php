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
 * Bookings of the stock with a key of a plugin or an external system, so that each is carried out only once
 * (docs/plugins/bestellung-bestand.md). Entries are deleted after 90 days. Repeating the migration changes nothing.
 */
class Migrations_Migration3375 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_stock_booking` (
  `source` varchar(255) COLLATE utf8mb4_bin NOT NULL,
  `booking_key` varchar(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `variant_id` int(11) unsigned NOT NULL,
  `quantity` bigint(20) NOT NULL,
  `stock_before` int(11) NOT NULL,
  `booked_at` datetime NOT NULL,
  PRIMARY KEY (`source`, `booking_key`),
  KEY `booked_at` (`booked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
