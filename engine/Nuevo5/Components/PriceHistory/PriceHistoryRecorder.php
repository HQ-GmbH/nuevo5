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
 * Writes the price history (table s_nuevo5_price_history) that is the basis of the lowest price of the last 30 days
 * (§ 11 PAngV).
 *
 * One row exists per price interval of a price (variant, customer group, graduated price step). A change of the price or
 * of the crossed-out price closes the open row and opens a new one. A removed price is recorded as an open row
 * without a price, so that its interval ends.
 *
 * Series of reductions (§ 11 para. 2 PAngV): a reduction that follows a reduction of the same price within
 * SERIES_MAX_GAP_DAYS continues the series; the reference period then stays before the start of the series. The
 * period is an interpretation of "stepwise and without interruption" and has to be verified.
 */
class PriceHistoryRecorder
{
    public const TABLE = 's_nuevo5_price_history';

    /**
     * A further reduction continues the series only if the previous step is not older than this (interpretation of
     * § 11 para. 2 PAngV, to be verified). A shorter series gives a reference value close to the current price and
     * therefore never overstates the reduction.
     */
    public const SERIES_MAX_GAP_DAYS = 30;

    private const DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Records the state of one price. Returns true if a row was written.
     *
     * @param float|null $price       Net price as stored in s_articles_prices, null if the price was removed
     * @param float|null $pseudoPrice Crossed-out price as stored in s_articles_prices
     */
    public function record(
        int $articleDetailId,
        string $customerGroupKey,
        int $from,
        ?float $price,
        ?float $pseudoPrice,
        ?DateTimeInterface $at = null,
        bool $seed = false
    ): bool {
        $at ??= new DateTimeImmutable();
        $now = $at->format(self::DATE_FORMAT);

        $open = $this->connection->fetchAssociative(
            'SELECT id, price, pseudoprice, valid_from, series_start, is_reduction FROM ' . self::TABLE
            . ' WHERE article_detail_id = :detail AND customer_group_key = :grp AND price_from = :from AND valid_until IS NULL'
            . ' ORDER BY id DESC LIMIT 1',
            ['detail' => $articleDetailId, 'grp' => $customerGroupKey, 'from' => $from]
        );

        if ($open === false) {
            if ($price === null) {
                return false;
            }
            $this->insert($articleDetailId, $customerGroupKey, $from, $price, $pseudoPrice, $now, $now, false, $seed);

            return true;
        }

        $openPrice = $open['price'] === null ? null : (float) $open['price'];
        $openPseudo = $open['pseudoprice'] === null ? null : (float) $open['pseudoprice'];
        if ($openPrice === $price && $openPseudo === $pseudoPrice) {
            return false;
        }

        // The interval of the old row never ends before it began (clock differences, imports with old dates).
        $until = max($now, (string) $open['valid_from']);
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET valid_until = :until WHERE id = :id',
            ['until' => $until, 'id' => $open['id']]
        );

        [$isReduction, $seriesStart] = $this->series($open, $openPrice, $price, $until, $at);

        $this->insert($articleDetailId, $customerGroupKey, $from, $price, $pseudoPrice, $until, $seriesStart, $isReduction, $seed);

        return true;
    }

    /**
     * @param array<string, mixed> $open
     *
     * @return array{0: bool, 1: string}
     */
    private function series(array $open, ?float $openPrice, ?float $price, string $now, DateTimeInterface $at): array
    {
        if ($price === null || $openPrice === null) {
            return [false, $now];
        }

        $wasReduction = (bool) $open['is_reduction'];

        if ($price < $openPrice) {
            $limit = DateTimeImmutable::createFromInterface($at)->modify('-' . self::SERIES_MAX_GAP_DAYS . ' days')->format(self::DATE_FORMAT);
            if ($wasReduction && (string) $open['valid_from'] >= $limit) {
                return [true, (string) $open['series_start']];
            }

            return [true, $now];
        }

        if ($price === $openPrice && $wasReduction) {
            // Only the crossed-out price changed during a reduction.
            return [true, (string) $open['series_start']];
        }

        return [false, $now];
    }

    private function insert(
        int $articleDetailId,
        string $customerGroupKey,
        int $from,
        ?float $price,
        ?float $pseudoPrice,
        string $validFrom,
        string $seriesStart,
        bool $isReduction,
        bool $seed
    ): void {
        $this->connection->insert(self::TABLE, [
            'article_detail_id' => $articleDetailId,
            'customer_group_key' => $customerGroupKey,
            'price_from' => $from,
            'price' => $price,
            'pseudoprice' => $pseudoPrice,
            'valid_from' => $validFrom,
            'valid_until' => null,
            'series_start' => $seriesStart,
            'is_reduction' => (int) $isReduction,
            'is_seed' => (int) $seed,
        ]);
    }
}
