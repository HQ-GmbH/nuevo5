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
 * Records the search index has to read again (Nuevo5\Components\Search\SearchIndexChanges) and the words the last rebuild
 * left out as filler words; field 0 marks that they are complete. The new key finds the entries of one record. No personal data.
 */
class Migrations_Migration3381 extends AbstractMigration
{
    public function up($modus)
    {
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_search_index_changes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `element_id` int(11) unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        // Collation of s_search_keywords: which words count as the same has to agree
        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_search_filler_words` (
  `field_id` int(11) NOT NULL,
  `keyword` varchar(255) COLLATE utf8_unicode_ci NOT NULL,
  PRIMARY KEY (`field_id`, `keyword`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci ROW_FORMAT=DYNAMIC
SQL);
        $key = $this->connection->query("SHOW INDEX FROM `s_search_index` WHERE Key_name = 'element'");
        if ($key === false || $key->fetch() === false) {
            $this->addSql('ALTER TABLE `s_search_index` ADD KEY `element` (`elementID`, `fieldID`)');
        }
    }
}
