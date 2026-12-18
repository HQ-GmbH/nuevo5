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
 * Price history for the lowest price of the last 30 days (§ 11 PAngV, docs/ROADMAP.md R7).
 *
 * One row per price interval of a price (variant, customer group, graduated price step). The prices that exist when
 * this migration runs are copied as "seed" rows: nothing is known about earlier prices, so the storefront shows no
 * reference value for them until 30 days of history exist.
 */
class Migrations_Migration3070 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_price_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `article_detail_id` int(11) unsigned NOT NULL,
  `customer_group_key` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `price_from` int(11) unsigned NOT NULL DEFAULT 1,
  `price` double DEFAULT NULL,
  `pseudoprice` double DEFAULT NULL,
  `valid_from` datetime NOT NULL,
  `valid_until` datetime DEFAULT NULL,
  `series_start` datetime NOT NULL,
  `is_reduction` tinyint(1) NOT NULL DEFAULT 0,
  `is_seed` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `price_key` (`article_detail_id`,`customer_group_key`,`price_from`,`valid_until`),
  KEY `valid_until` (`valid_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
INSERT INTO `s_nuevo5_price_history`
  (`article_detail_id`, `customer_group_key`, `price_from`, `price`, `pseudoprice`, `valid_from`, `valid_until`, `series_start`, `is_reduction`, `is_seed`)
SELECT p.`articledetailsID`, p.`pricegroup`, p.`from`, p.`price`, p.`pseudoprice`, NOW(), NULL, NOW(), 0, 1
FROM `s_articles_prices` p
WHERE p.`pricegroup` IS NOT NULL
SQL);

        $this->addSql(<<<'SQL'
INSERT INTO `s_crontab` (`name`, `action`, `next`, `start`, `interval`, `active`, `disable_on_error`, `end`, `pluginID`)
VALUES ('Price history (lowest price of 30 days)', 'Nuevo5PriceHistory', NOW(), NULL, 3600, 1, 0, NOW(), NULL)
SQL);
    }
}
