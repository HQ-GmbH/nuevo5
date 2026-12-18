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

namespace Nuevo5\Components\PriceHistory;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Determines the lowest price of the last 30 days before a price reduction (§ 11 PAngV).
 *
 * The reference period ends where the reduction began (the start of the series for stepwise reductions). If the
 * price was not reduced (for example only a crossed-out price was added), the period ends now: then the price charged
 * so far is the reference. Prices are net values as stored in s_articles_prices; the caller converts them.
 *
 * Values are loaded for many prices with one query (preload) and kept for the rest of the request, so that listings
 * do not cause one query per product.
 */
class LowestPriceProvider
{
    public const PERIOD_DAYS = 30;

    /**
     * @var array<string, array{current: float, lowest: float|null}|false>
     */
    private array $cache = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<int>    $articleDetailIds
     * @param list<string> $customerGroupKeys
     */
    public function preload(array $articleDetailIds, array $customerGroupKeys, ?DateTimeInterface $now = null): void
    {
        $articleDetailIds = array_values(array_unique(array_map('intval', $articleDetailIds)));
        $customerGroupKeys = array_values(array_unique(array_map('strval', $customerGroupKeys)));

        $missing = [];
        foreach ($articleDetailIds as $id) {
            foreach ($customerGroupKeys as $group) {
                if (!\array_key_exists($this->key($id, $group, 1), $this->cache)) {
                    $missing[$id] = $id;
                }
            }
        }
        if ($missing === [] || $customerGroupKeys === []) {
            return;
        }

        $now ??= new DateTimeImmutable();
        $t = PriceHistoryRecorder::TABLE;
        $days = self::PERIOD_DAYS;
        $end1 = 'IF(cur.is_reduction = 1, cur.series_start, :end1)';
        $end2 = 'IF(cur.is_reduction = 1, cur.series_start, :end2)';
        $end3 = 'IF(cur.is_reduction = 1, cur.series_start, :end3)';

        // The end of the reference period if the price was not reduced; one second added so that a row valid from
        // "now" is included.
        $end = DateTimeImmutable::createFromInterface($now)->modify('+1 second')->format('Y-m-d H:i:s');

        $rows = $this->connection->fetchAllAssociative(
            'SELECT cur.article_detail_id, cur.customer_group_key, cur.price_from, cur.price AS current_price,'
            . " (SELECT MIN(h.price) FROM {$t} h WHERE h.article_detail_id = cur.article_detail_id"
            . ' AND h.customer_group_key = cur.customer_group_key AND h.price_from = cur.price_from AND h.price IS NOT NULL'
            . " AND h.valid_from < {$end1} AND (h.valid_until IS NULL OR h.valid_until > DATE_SUB({$end2}, INTERVAL {$days} DAY))) AS lowest,"
            // Seed rows: the history is incomplete if it began inside the reference period.
            . " EXISTS (SELECT 1 FROM {$t} s WHERE s.article_detail_id = cur.article_detail_id"
            . ' AND s.customer_group_key = cur.customer_group_key AND s.price_from = cur.price_from AND s.is_seed = 1'
            . " AND s.valid_from > DATE_SUB({$end3}, INTERVAL {$days} DAY)) AS incomplete"
            . " FROM {$t} cur WHERE cur.valid_until IS NULL AND cur.price IS NOT NULL"
            . ' AND cur.article_detail_id IN (:ids) AND cur.customer_group_key IN (:groups)',
            [
                'end1' => $end,
                'end2' => $end,
                'end3' => $end,
                'ids' => array_values($missing),
                'groups' => $customerGroupKeys,
            ],
            ['ids' => ArrayParameterType::INTEGER, 'groups' => ArrayParameterType::STRING]
        );

        foreach ($missing as $id) {
            foreach ($customerGroupKeys as $group) {
                $this->cache[$this->key($id, $group, 1)] = false;
            }
        }
        foreach ($rows as $row) {
            $this->cache[$this->key((int) $row['article_detail_id'], (string) $row['customer_group_key'], (int) $row['price_from'])] = [
                'current' => (float) $row['current_price'],
                'lowest' => ($row['lowest'] === null || (bool) $row['incomplete']) ? null : (float) $row['lowest'],
            ];
        }
    }

    /**
     * Returns the net price now valid and the lowest net price of the reference period (null if it is unknown, for
     * example for new prices or while the history is shorter than 30 days), or null if the price is not recorded.
     *
     * @return array{current: float, lowest: float|null}|null
     */
    public function get(int $articleDetailId, string $customerGroupKey, int $from = 1, ?DateTimeInterface $now = null): ?array
    {
        $key = $this->key($articleDetailId, $customerGroupKey, $from);
        if (!\array_key_exists($key, $this->cache)) {
            $this->preload([$articleDetailId], [$customerGroupKey], $now);
        }

        $entry = $this->cache[$key] ?? false;

        return $entry === false ? null : $entry;
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    private function key(int $articleDetailId, string $customerGroupKey, int $from): string
    {
        return $articleDetailId . '|' . $customerGroupKey . '|' . $from;
    }
}
