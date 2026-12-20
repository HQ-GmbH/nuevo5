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
 * OSS: suggested tax rules for the EU countries (decision of 20.12.2026; docs/handbuch/datev-export.md, "OSS"). For
 * every EU country except Germany, every tax group with 19 % and every customer group one rule with the standard rate
 * of the country, INACTIVE, so the tax calculation does not change; the operator switches them on with "OSS anwenden".
 * Existing rules (same country, tax group and customer group, without state) are never touched; no rule is created
 * there. The created rules are listed in s_nuevo5_datev_oss_rules with country, tax group and customer group, so
 * only they are switched or updated later (a reused rule ID of a deleted rule does not match).
 *
 * Values are literals (the updater runs migrations without the autoloader of the shop); they must equal
 * Nuevo5\Components\Datev\OssVatRates::RATES (standard rates; source: European Commission, Your Europe, "VAT rules
 * and rates", last checked 13.07.2026). A test compares them.
 */
class Migrations_Migration3192 extends AbstractMigration
{
    public const STANDARD_RATES = [
        'AT' => '20.00', 'BE' => '21.00', 'BG' => '20.00', 'CY' => '19.00', 'CZ' => '21.00', 'DK' => '25.00',
        'EE' => '24.00', 'GR' => '24.00', 'ES' => '21.00', 'FI' => '25.50', 'FR' => '20.00', 'HR' => '25.00',
        'HU' => '27.00', 'IE' => '23.00', 'IT' => '22.00', 'LT' => '21.00', 'LU' => '17.00', 'LV' => '21.00',
        'MT' => '18.00', 'NL' => '21.00', 'PL' => '23.00', 'PT' => '23.00', 'RO' => '21.00', 'SE' => '25.00',
        'SI' => '22.00', 'SK' => '23.00',
    ];

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_datev_oss_rules` (
  `rule_id` int(11) unsigned NOT NULL,
  `country` char(2) COLLATE utf8mb4_unicode_ci NOT NULL,
  `country_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `customer_group_id` int(11) NOT NULL,
  `kind` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`rule_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        foreach (self::STANDARD_RATES as $country => $rate) {
            $this->addSql(sprintf(<<<'SQL'
INSERT INTO s_core_tax_rules (areaID, countryID, stateID, groupID, customer_groupID, tax, name, active)
SELECT c.areaID, c.id, NULL, t.id, g.id, %1$s, 'OSS-Vorbelegung %2$s', 0
FROM s_core_countries c
JOIN s_core_tax t ON t.tax = 19.00
JOIN s_core_customergroups g
WHERE c.countryiso = '%2$s'
  AND c.id = (SELECT MIN(c2.id) FROM s_core_countries c2 WHERE c2.countryiso = '%2$s')
  AND NOT EXISTS (
    SELECT 1 FROM s_core_tax_rules r
    WHERE r.countryID = c.id AND r.groupID = t.id AND r.customer_groupID = g.id AND r.stateID IS NULL
  )
SQL, $rate, $country));
        }

        $this->addSql(<<<'SQL'
INSERT INTO s_nuevo5_datev_oss_rules (rule_id, country, country_id, group_id, customer_group_id, kind, created_at)
SELECT r.id, c.countryiso, r.countryID, r.groupID, r.customer_groupID, 'standard', NOW()
FROM s_core_tax_rules r
JOIN s_core_countries c ON c.id = r.countryID
WHERE r.name = CONCAT('OSS-Vorbelegung ', c.countryiso) AND r.active = 0 AND r.stateID IS NULL
ON DUPLICATE KEY UPDATE country = VALUES(country), country_id = VALUES(country_id), group_id = VALUES(group_id),
  customer_group_id = VALUES(customer_group_id), kind = VALUES(kind)
SQL);
    }
}
