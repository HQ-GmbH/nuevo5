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
use Doctrine\DBAL\Connection;

/**
 * Brings the price history in line with s_articles_prices and removes old rows.
 *
 * Changes made through the models (backend, REST API, import via models) are recorded immediately by
 * PriceHistorySubscriber. Everything that writes to s_articles_prices directly (SQL, DQL bulk updates, plugins) is
 * caught here by the cron job; such a change is then dated with the time of detection.
 */
class PriceHistorySynchronizer
{
    private const CHUNK = 1000;

    /**
     * Rows are kept this long beyond the 30 days that are needed (safety margin).
     */
    private const RETENTION_DAYS = 31;

    public function __construct(
        private readonly Connection $connection,
        private readonly PriceHistoryRecorder $recorder
    ) {
    }

    /**
     * Records all differences between s_articles_prices and the open history rows. Returns the number of rows written.
     */
    public function sync(?DateTimeInterface $now = null): int
    {
        $now ??= new DateTimeImmutable();
        $written = 0;

        // New and changed prices. The loop ends when a chunk brings no further change.
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT p.articledetailsID AS detail_id, p.pricegroup AS grp, p.`from` AS price_from, p.price, p.pseudoprice'
                . ' FROM s_articles_prices p'
                . ' LEFT JOIN ' . PriceHistoryRecorder::TABLE . ' h ON h.article_detail_id = p.articledetailsID'
                . ' AND h.customer_group_key = p.pricegroup AND h.price_from = p.`from` AND h.valid_until IS NULL'
                . ' WHERE p.pricegroup IS NOT NULL'
                . ' AND (h.id IS NULL OR NOT (h.price <=> p.price) OR NOT (h.pseudoprice <=> p.pseudoprice))'
                . ' LIMIT ' . self::CHUNK
            );
            $changed = 0;
            foreach ($rows as $row) {
                if ($this->recorder->record(
                    (int) $row['detail_id'],
                    (string) $row['grp'],
                    (int) $row['price_from'],
                    $row['price'] === null ? null : (float) $row['price'],
                    $row['pseudoprice'] === null ? null : (float) $row['pseudoprice'],
                    $now
                )) {
                    ++$changed;
                }
            }
            $written += $changed;
        } while ($changed > 0 && \count($rows) === self::CHUNK);

        // Removed prices.
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT h.article_detail_id, h.customer_group_key, h.price_from FROM ' . PriceHistoryRecorder::TABLE . ' h'
                . ' LEFT JOIN s_articles_prices p ON p.articledetailsID = h.article_detail_id'
                . ' AND p.pricegroup = h.customer_group_key AND p.`from` = h.price_from'
                . ' WHERE h.valid_until IS NULL AND h.price IS NOT NULL AND p.id IS NULL LIMIT ' . self::CHUNK
            );
            $changed = 0;
            foreach ($rows as $row) {
                if ($this->recorder->record((int) $row['article_detail_id'], (string) $row['customer_group_key'], (int) $row['price_from'], null, null, $now)) {
                    ++$changed;
                }
            }
            $written += $changed;
        } while ($changed > 0 && \count($rows) === self::CHUNK);

        return $written;
    }

    /**
     * Deletes rows that no longer influence any reference value: closed rows that ended more than 31 days before the
     * reference period of the current row begins, and everything of prices that were removed more than 31 days ago.
     * Returns the number of deleted rows.
     */
    public function cleanup(?DateTimeInterface $now = null): int
    {
        $now ??= new DateTimeImmutable();
        $t = PriceHistoryRecorder::TABLE;
        $params = ['now' => $now->format('Y-m-d H:i:s'), 'days' => self::RETENTION_DAYS];
        $deleted = 0;

        // Closed rows older than the retention period measured from the start of the reference period (the
        // beginning of the series for reductions, now otherwise).
        $deleted += (int) $this->connection->executeStatement(
            "DELETE h FROM {$t} h INNER JOIN {$t} cur ON cur.article_detail_id = h.article_detail_id"
            . ' AND cur.customer_group_key = h.customer_group_key AND cur.price_from = h.price_from AND cur.valid_until IS NULL'
            . ' WHERE h.valid_until IS NOT NULL'
            . ' AND h.valid_until < DATE_SUB(IF(cur.is_reduction = 1, cur.series_start, :now), INTERVAL :days DAY)',
            $params
        );

        // Removed prices: the open row without a price is kept for the retention period only.
        $deleted += (int) $this->connection->executeStatement(
            "DELETE FROM {$t} WHERE valid_until IS NULL AND price IS NULL AND valid_from < DATE_SUB(:now, INTERVAL :days DAY)",
            $params
        );

        // Closed rows of prices without an open row.
        $deleted += (int) $this->connection->executeStatement(
            "DELETE h FROM {$t} h LEFT JOIN {$t} cur ON cur.article_detail_id = h.article_detail_id"
            . ' AND cur.customer_group_key = h.customer_group_key AND cur.price_from = h.price_from AND cur.valid_until IS NULL'
            . ' WHERE h.valid_until IS NOT NULL AND cur.id IS NULL AND h.valid_until < DATE_SUB(:now, INTERVAL :days DAY)',
            $params
        );

        return $deleted;
    }
}
