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
 * Positions of accounting documents as they were when the document was created (Nuevo5\Components\Document), so that an
 * invoice can be cancelled or credited in several parts and later changes of the order do not matter:
 * - s_nuevo5_document_contents: one row per document, with its invoice, how the amounts count and a checksum
 * - s_nuevo5_document_positions: the positions
 * No foreign keys: the positions of an order may be changed later. Existing documents get no positions, as their orders may
 * have been changed since. Repeating the migration changes nothing.
 */
class Migrations_Migration3390 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_document_contents` (
  `document_id` int(11) NOT NULL,
  `source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `invoice_document_id` int(11) DEFAULT NULL,
  `amount_is_net` tinyint(1) NOT NULL DEFAULT 0,
  `net_prices` tinyint(1) NOT NULL DEFAULT 0,
  `tax_free` tinyint(1) NOT NULL DEFAULT 0,
  `proportional_tax` tinyint(1) NOT NULL DEFAULT 0,
  `currency` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `currency_factor` decimal(20,8) NOT NULL DEFAULT 1,
  `sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`document_id`),
  KEY `invoice_document_id` (`invoice_document_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_document_positions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `document_id` int(11) NOT NULL,
  `position` int(11) NOT NULL,
  `order_detail_id` int(11) DEFAULT NULL,
  `invoice_position` int(11) DEFAULT NULL,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `modus` int(11) NOT NULL DEFAULT 0,
  `number` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `name` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_net` decimal(18,6) NOT NULL,
  `unit_gross` decimal(18,6) NOT NULL,
  `amount_net` decimal(15,2) NOT NULL,
  `amount_gross` decimal(15,2) NOT NULL,
  `tax_rate` decimal(8,3) NOT NULL,
  `tax_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_position` (`document_id`, `position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }
}
