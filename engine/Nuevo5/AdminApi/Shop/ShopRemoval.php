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

use Doctrine\DBAL\Connection;

/**
 * Removes what belongs to a shop only, before the shop itself is deleted: hardly any of these tables has a foreign key.
 * Statistics and reviews stay.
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
    }
}
