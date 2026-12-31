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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Article\ArticleFilterFields;
use Nuevo5\AdminApi\ImageCheck\MissingImages;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\RecordLabels;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SqlCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;
use Nuevo5\Components\Legal\GpsrCheck;

/**
 * Active articles that customers do not see or cannot buy although they should. The rules follow the queries of the
 * shop (docs/backend/system-check.md, "Regeln der Datenprüfungen").
 */
final class ArticleChecks implements SystemCheckProvider
{
    private const RIGHTS = [['article', 'read']];

    /**
     * The shop joins main variant, its attributes and the tax: without one of them the article is missing everywhere.
     */
    private const MAIN_VARIANT = "SELECT a.id AS entity_id,
            CASE WHEN d.id IS NULL THEN 'missing' WHEN att.id IS NULL THEN 'no_attributes' ELSE 'inactive' END AS reason
        FROM s_articles a
        LEFT JOIN s_articles_details d ON d.id = a.main_detail_id AND d.articleID = a.id
        LEFT JOIN s_articles_attributes att ON att.articledetailsID = d.id
        WHERE a.active = 1 AND (d.id IS NULL OR att.id IS NULL OR d.active <> 1)";

    private const TAX = "SELECT a.id AS entity_id, 'missing' AS reason
        FROM s_articles a LEFT JOIN s_core_tax t ON t.id = a.taxID WHERE a.active = 1 AND t.id IS NULL";

    /**
     * A customer group without prices of its own uses those of the group EK: that is no finding. STRAIGHT_JOIN: reading
     * the prices once and looking up the few matching variants is ten times faster than starting with all articles.
     */
    private const PRICE = "SELECT d.id AS entity_id, 'EK' AS reason
        FROM s_articles a
        JOIN s_articles_details d ON d.articleID = a.id AND d.active = 1
        LEFT JOIN s_articles_prices p ON p.articledetailsID = d.id
            AND p.pricegroup = 'EK' AND p.`from` = 1 AND p.price > 0
        WHERE a.active = 1 AND p.id IS NULL
        UNION ALL
        SELECT DISTINCT STRAIGHT_JOIN d.id, p.pricegroup
        FROM s_articles_prices p
        JOIN s_articles_details d ON d.id = p.articledetailsID AND d.active = 1
        JOIN s_articles a ON a.id = d.articleID AND a.active = 1
        WHERE p.pricegroup <> 'EK' AND p.`from` = 1 AND p.price <= 0";

    /**
     * CAST('beliebig') is 0, as (int) in the basket.
     * STRAIGHT_JOIN as above.
     */
    private const PRICE_STEPS = "SELECT DISTINCT s.articledetailsID AS entity_id, s.pricegroup AS reason
        FROM (
            SELECT STRAIGHT_JOIN p.articledetailsID, p.pricegroup, p.`from` AS start_quantity, CAST(p.`to` AS UNSIGNED) AS end_quantity,
                LAG(p.`from`) OVER w AS previous_start, LEAD(p.`from`) OVER w AS next_start
            FROM s_articles_prices p
            JOIN s_articles_details d ON d.id = p.articledetailsID AND d.active = 1
            JOIN s_articles a ON a.id = d.articleID AND a.active = 1
            WHERE p.`from` > 1 OR p.`to` <> 'beliebig'
            WINDOW w AS (PARTITION BY p.articledetailsID, p.pricegroup ORDER BY p.`from`, p.id)
        ) s
        WHERE (s.previous_start IS NULL AND s.start_quantity <> 1)
            OR (s.next_start IS NOT NULL AND s.next_start <> s.end_quantity + 1)
            OR (s.next_start IS NULL AND s.end_quantity <> 0)";

    /**
     * Graduated prices of its own and a quantity discount of its price group: the shop takes off both. Customer groups
     * without prices of their own use those of the group EK. STRAIGHT_JOIN: half the time if all articles have both.
     */
    private const PRICE_GROUP_STEPS = "SELECT a.id AS entity_id, 'both' AS reason
        FROM s_articles a
        WHERE a.active = 1 AND a.pricegroupActive = 1 AND EXISTS (
            SELECT STRAIGHT_JOIN 1 FROM s_articles_details d
            JOIN s_articles_prices p ON p.articledetailsID = d.id AND p.`from` > 1
            JOIN s_core_pricegroups_discounts g ON g.groupID = a.pricegroupID AND g.discount > 0
            JOIN s_core_customergroups c ON c.id = g.customergroupID
            WHERE d.articleID = a.id AND d.active = 1
                AND (c.groupkey = p.pricegroup OR (p.pricegroup = 'EK' AND NOT EXISTS (
                    SELECT 1 FROM s_articles_prices o WHERE o.articledetailsID = d.id AND o.pricegroup = c.groupkey))))";

    private const NOT_IN_SHOP = "SELECT a.id AS entity_id, 'no_shop' AS reason
        FROM s_articles a
        WHERE a.active = 1 AND NOT EXISTS (
            SELECT 1 FROM s_articles_categories_ro ro
            JOIN s_core_shops s ON s.category_id = ro.categoryID AND s.active = 1
            WHERE ro.articleID = a.id)";

    private const IMAGE_MISSING = "SELECT a.id AS entity_id, 'missing' AS reason
        FROM s_articles a WHERE a.active = 1 AND NOT " . ArticleFilterFields::HAS_IMAGE;

    private const IMAGE_BROKEN = "SELECT DISTINCT a.id AS entity_id, 'media' AS reason
        FROM s_articles_img i JOIN s_articles a ON a.id = i.articleID AND a.active = 1
        LEFT JOIN s_media m ON m.id = i.media_id
        WHERE i.parent_id IS NULL AND m.id IS NULL
        UNION ALL
        SELECT a.id, 'cover'
        FROM s_articles a JOIN s_articles_img i ON i.articleID = a.id AND i.parent_id IS NULL
        WHERE a.active = 1 GROUP BY a.id HAVING SUM(i.main = 1) = 0";

    /**
     * Only if other variants of the article have a picture of their own: many articles have the same picture for all
     * variants on purpose. The page "missing-images" lists every variant without one.
     */
    private const VARIANT_IMAGE = "SELECT d.id AS entity_id, 'missing' AS reason
        FROM s_articles a JOIN s_articles_details d ON d.articleID = a.id AND d.active = 1
        WHERE a.active = 1 AND a.configurator_set_id IS NOT NULL
            AND " . MissingImages::OTHERS_HAVE_IMAGE . ' AND NOT ' . MissingImages::VARIANT_HAS_IMAGE;

    private const BASE_PRICE = "SELECT d.id AS entity_id, IF(COALESCE(d.referenceunit, 0) = 0, 'no_reference', 'no_unit') AS reason
        FROM s_articles_details d
        JOIN s_articles a ON a.id = d.articleID AND a.active = 1
        LEFT JOIN s_core_units u ON u.id = d.unitID
        WHERE d.active = 1 AND d.purchaseunit > 0 AND d.purchaseunit <> 1
            AND (COALESCE(d.referenceunit, 0) = 0 OR u.id IS NULL)";

    private const PURCHASE_LIMITS = "SELECT d.id AS entity_id, 'max_below_min' AS reason
        FROM s_articles_details d JOIN s_articles a ON a.id = d.articleID AND a.active = 1
        WHERE d.active = 1 AND d.maxpurchase > 0 AND d.maxpurchase < d.minpurchase";

    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly Connection $connection,
        private readonly MissingImages $images,
    ) {
    }

    /**
     * @return iterable<SystemCheck>
     */
    public function checks(): iterable
    {
        yield $this->sql('article-main-variant', self::MAIN_VARIANT, [
            'missing' => [Severity::Error, RecordLabels::ARTICLE],
            'no_attributes' => [Severity::Error, RecordLabels::ARTICLE],
            'inactive' => [Severity::Warning, RecordLabels::ARTICLE],
        ]);
        yield $this->sql('article-tax', self::TAX, ['missing' => [Severity::Error, RecordLabels::ARTICLE]]);
        yield $this->sql('article-price', self::PRICE, [
            'EK' => [Severity::Error, RecordLabels::VARIANT, 'no_price'],
            SqlCheck::OTHER => [Severity::Warning, RecordLabels::VARIANT, 'group_without_price'],
        ]);
        yield $this->sql('article-price-steps', self::PRICE_STEPS, [SqlCheck::OTHER => [Severity::Error, RecordLabels::VARIANT, 'gap']], onDemand: true);
        yield $this->sql('article-price-group-steps', self::PRICE_GROUP_STEPS, ['both' => [Severity::Hint, RecordLabels::ARTICLE]]);
        yield $this->sql('article-not-in-shop', self::NOT_IN_SHOP, ['no_shop' => [Severity::Warning, RecordLabels::ARTICLE]]);
        yield $this->sql('article-image-missing', self::IMAGE_MISSING, ['missing' => [Severity::Hint, RecordLabels::ARTICLE]]);
        yield $this->sql('article-image-broken', self::IMAGE_BROKEN, [
            'media' => [Severity::Warning, RecordLabels::ARTICLE],
            'cover' => [Severity::Warning, RecordLabels::ARTICLE],
        ]);
        yield $this->sql('article-variant-image', self::VARIANT_IMAGE, ['missing' => [Severity::Hint, RecordLabels::VARIANT]]);
        yield new ListCheck('article-image-file', SystemCheck::GROUP_DATA, self::RIGHTS, $this->acknowledgements, function (): iterable {
            if ($this->images->searchedAt() === null) {
                yield CheckFinding::of('never_searched', Severity::Unknown);
            }
            $count = $this->images->countLostFiles();
            if ($count > 0) {
                yield CheckFinding::of('missing', Severity::Warning, count: $count);
            }
        });
        yield $this->sql('article-base-price', self::BASE_PRICE, [
            'no_reference' => [Severity::Warning, RecordLabels::VARIANT],
            'no_unit' => [Severity::Warning, RecordLabels::VARIANT],
        ]);
        yield $this->sql('article-purchase-limits', self::PURCHASE_LIMITS, ['max_below_min' => [Severity::Error, RecordLabels::VARIANT]]);
        yield new ListCheck('article-gpsr', SystemCheck::GROUP_DATA, self::RIGHTS, $this->acknowledgements, function (): iterable {
            $gpsr = new GpsrCheck($this->connection);
            $count = $gpsr->isActive() ? $gpsr->countArticles() : 0;
            if ($count > 0) {
                yield CheckFinding::of('missing', Severity::Warning, count: $count);
            }
        });
    }

    /**
     * @param array<string, array{0: Severity, 1: string, 2?: string}> $reasons
     */
    private function sql(string $key, string $sql, array $reasons, bool $onDemand = false): SqlCheck
    {
        return new SqlCheck($key, SystemCheck::GROUP_DATA, self::RIGHTS, $this->connection, $sql, $reasons, $onDemand);
    }
}
