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

namespace Nuevo5\AdminApi\Shop;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Removes what belongs to a shop only, before the shop itself is deleted: hardly any of these tables has a foreign key.
 * Reviews and statistics stay, except those of the search.
 */
final class ShopRemoval
{
    /**
     * Table => column with the ID of the shop
     */
    private const TABLES = [
        's_core_config_values' => 'shop_id',
        's_core_templates_config_values' => 'shop_id',
        's_core_snippets' => 'shopID',
        's_core_rewrite_urls' => 'subshopID',
        's_core_paymentmeans_subshops' => 'subshopID',
        's_core_config_mails_attachments' => 'shopID',
        's_emotion_shops' => 'shop_id',
        's_sitemap_custom' => 'shop_id',
        's_sitemap_exclude' => 'shop_id',
        's_articles_categories_seo' => 'shop_id',
        's_emarketing_lastarticles' => 'shopID',
        's_benchmark_config' => 'shop_id',
        // Text columns, and the copy of the article translations for the search
        's_core_translations' => 'objectlanguage',
        's_articles_translations' => 'languageID',
        's_articles_notification' => 'language',
    ];

    /**
     * Tables of the bundled plugin "HQ Enterprise Search". Those of the statistics and synonyms refer to the shop with a
     * foreign key, which would keep it from being deleted. They exist as soon as the plugin was installed once, also
     * while it is switched off, so the plugin cannot do this itself.
     */
    private const SEARCH_PLUGIN_TABLES = [
        's_plugin_hq_enterprise_search_statistics',
        's_plugin_hq_enterprise_search_synonym_groups',
        's_plugin_hq_enterprise_search_relevance',
        's_plugin_hq_enterprise_search_settings',
    ];

    private const SYNONYMS = 's_plugin_hq_enterprise_search_synonyms';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function removeAssignments(int $shopId): void
    {
        foreach (self::TABLES as $table => $column) {
            $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE %s = ?', $table, $column), [(string) $shopId]);
        }
        foreach (ShopUsages::SHOP_LISTS as [$table, $column]) {
            $this->connection->executeStatement(
                sprintf("UPDATE %s SET %s = REPLACE(%s, ?, '|') WHERE %s LIKE ?", $table, $column, $column, $column),
                ['|' . $shopId . '|', '%|' . $shopId . '|%']
            );
        }
        $this->removeSearchData($shopId);
    }

    /**
     * Search terms of the visitors, and the search settings, synonyms and relevance of the shop. Part of
     * removeAssignments(). The REST API deletes a shop without that, but not without this.
     */
    public function removeSearchData(int $shopId): void
    {
        $this->connection->executeStatement('DELETE FROM s_statistics_search WHERE shop_id = ?', [$shopId]);

        $existing = $this->connection->fetchFirstColumn(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?)',
            [[self::SYNONYMS, ...self::SEARCH_PLUGIN_TABLES]],
            [ArrayParameterType::STRING]
        );
        if (\in_array(self::SYNONYMS, $existing, true)) {
            $this->connection->executeStatement(
                'DELETE FROM ' . self::SYNONYMS . ' WHERE synonymGroupId IN (SELECT id FROM s_plugin_hq_enterprise_search_synonym_groups WHERE shopId = ?)',
                [$shopId]
            );
        }
        foreach (array_intersect(self::SEARCH_PLUGIN_TABLES, $existing) as $table) {
            $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE shopId = ?', [$shopId]);
        }
    }
}
