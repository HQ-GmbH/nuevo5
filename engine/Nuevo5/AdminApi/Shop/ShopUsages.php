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
use Nuevo5\AdminApi\Usage\TableUsageProvider;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;
use Nuevo5\AdminApi\Usage\UsageRule;

/**
 * Further usages of a shop. Content that is assigned to this shop only would appear in all shops without the
 * assignment, and rules for the shop would never or always apply, so both must be changed first.
 */
final class ShopUsages implements UsageProvider
{
    /**
     * Tables with the shops as text ("|1|2|", empty: all shops) by type
     */
    public const SHOP_LISTS = [
        'shop-page' => ['s_cms_static', 'shop_ids'],
        'form' => ['s_cms_support', 'shop_ids'],
        'blog-article' => ['s_blog', 'shop_ids'],
        'category' => ['s_categories', 'shops'],
    ];

    /**
     * Newsletters that are still to be sent
     */
    private const OPEN_NEWSLETTERS = '(0, 1)';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordType(): string
    {
        return 'shop';
    }

    public function usages(array $ids): array
    {
        $blocks = static fn (string $type, string $join, string $id = 'u.id', string $suggestion = Usage::SUGGEST_REASSIGN): UsageRule => new UsageRule($type, Usage::EFFECT_BLOCKS, $join, $id, $suggestion);
        $rules = [
            $blocks('withdrawal', 'JOIN s_nuevo5_withdrawal u ON u.shop_id = r.id', suggestion: Usage::SUGGEST_DEACTIVATE),
            $blocks('premium', 'JOIN s_addon_premiums u ON u.subshopID = r.id'),
            $blocks('newsletter', 'JOIN s_campaigns_mailings u ON u.languageID = r.id AND u.status IN ' . self::OPEN_NEWSLETTERS),
            $blocks('risk-rule', "JOIN s_core_rulesets u ON (u.rule1 IN ('SUBSHOP', 'SUBSHOPNOT') AND u.value1 = CAST(r.id AS CHAR)) OR (u.rule2 IN ('SUBSHOP', 'SUBSHOPNOT') AND u.value2 = CAST(r.id AS CHAR))"),
            // Without the times the shop notes there itself
            new UsageRule('setting', Usage::EFFECT_REMOVES, "JOIN s_core_config_values u ON u.shop_id = r.id JOIN s_core_config_elements e ON e.id = u.element_id AND e.name NOT IN ('routerlastupdate', 'fuzzysearchlastupdate', 'assetTimestamp')"),
            new UsageRule('theme-setting', Usage::EFFECT_REMOVES, 'JOIN s_core_templates_config_values u ON u.shop_id = r.id'),
            // Customers who wait for a mail when an article is available again
            new UsageRule('article-notification', Usage::EFFECT_REMOVES, 'JOIN s_articles_notification u ON u.language = CAST(r.id AS CHAR) AND u.send = 0'),
            new UsageRule('snippet', Usage::EFFECT_REMOVES, 'JOIN s_core_snippets u ON u.shopID = r.id'),
        ];
        foreach (self::SHOP_LISTS as $type => [$table, $column]) {
            $rules[] = $blocks($type, sprintf("JOIN %s u ON u.%s = CONCAT('|', r.id, '|')", $table, $column));
        }
        $usages = (new TableUsageProvider($this->connection, $this->recordType(), 's_core_shops', $rules))->usages($ids);
        foreach ($this->streams($ids) as $id => $streams) {
            $usages[$id][] = new Usage('customer-stream', \count($streams), Usage::EFFECT_BLOCKS, \array_slice($streams, 0, Usage::MAX_EXAMPLES), null, Usage::SUGGEST_REASSIGN);
        }

        return $usages;
    }

    /**
     * Shops named in the conditions of a customer stream: ordered or registered in a shop, or not.
     *
     * @return list<int>
     */
    public static function streamShopIds(string $conditions): array
    {
        $decoded = json_decode($conditions, true);
        $ids = [];
        foreach (\is_array($decoded) ? $decoded : [] as $class => $values) {
            if (\is_string($class) && preg_match('/(?:Ordered|Registered)InShopCondition(?:\||$)/D', $class) === 1 && \is_array($values['shopIds'] ?? null)) {
                array_push($ids, ...array_map(intval(...), array_filter($values['shopIds'], is_numeric(...))));
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<int>> IDs of the streams by shop
     */
    private function streams(array $ids): array
    {
        $found = [];
        foreach ($this->connection->fetchAllAssociative("SELECT id, conditions FROM s_customer_streams WHERE conditions LIKE '%InShopCondition%' ORDER BY id") as $stream) {
            foreach (array_intersect($ids, self::streamShopIds((string) $stream['conditions'])) as $id) {
                $found[$id][] = (int) $stream['id'];
            }
        }

        return $found;
    }
}
