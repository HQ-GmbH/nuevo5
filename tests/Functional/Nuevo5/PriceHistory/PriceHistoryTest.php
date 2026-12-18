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

namespace Shopware\Tests\Functional\Nuevo5\PriceHistory;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\PriceHistory\LowestPriceProvider;
use Nuevo5\Components\PriceHistory\PriceHistoryRecorder;
use Nuevo5\Components\PriceHistory\PriceHistorySynchronizer;
use PHPUnit\Framework\TestCase;
use Shopware\Models\Article\Price;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Lowest price of the last 30 days (§ 11 PAngV, docs/ROADMAP.md R7): recording, reference period, series of reductions,
 * synchronisation and cleanup.
 */
class PriceHistoryTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    private const DETAIL = 987654321;
    private const GROUP = 'EK';

    private Connection $connection;

    private PriceHistoryRecorder $recorder;

    private LowestPriceProvider $provider;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $container = Shopware()->Container();
        $this->connection = $container->get(Connection::class);
        $this->recorder = $container->get(PriceHistoryRecorder::class);
        $this->provider = new LowestPriceProvider($this->connection);
        $this->now = new DateTimeImmutable('2026-12-18 12:00:00');
        $this->connection->executeStatement('DELETE FROM s_nuevo5_price_history WHERE article_detail_id = ?', [self::DETAIL]);
    }

    public function testRecordWritesOnlyChanges(): void
    {
        static::assertTrue($this->record(10.0, null, '-40 days'));
        static::assertFalse($this->record(10.0, null, '-30 days'));
        static::assertTrue($this->record(8.0, 12.0, '-1 day'));

        $rows = $this->rows();
        static::assertCount(2, $rows);
        static::assertSame($rows[1]['valid_from'], $rows[0]['valid_until']);
        static::assertNull($rows[1]['valid_until']);
    }

    public function testLowestPriceBeforeReduction(): void
    {
        $this->record(5.0, null, '-100 days');
        $this->record(10.0, null, '-50 days');
        $this->record(8.0, 12.0, 'now');

        // The price of 5.00 ended more than 30 days before the reduction.
        static::assertSame(10.0, $this->lowest());
    }

    public function testLowestPriceInsidePeriodCounts(): void
    {
        $this->record(10.0, null, '-40 days');
        $this->record(7.0, null, '-20 days');
        $this->record(10.0, null, '-10 days');
        $this->record(8.0, 12.0, 'now');

        static::assertSame(7.0, $this->lowest());
    }

    public function testStepwiseReductionKeepsReferenceBeforeFirstStep(): void
    {
        $this->record(10.0, 15.0, '-40 days');
        $this->record(9.0, 15.0, '-5 days');
        $this->record(8.0, 15.0, 'now');

        // § 11 para. 2 PAngV: the first step (9.00) does not become the reference.
        static::assertSame(10.0, $this->lowest());
    }

    public function testReductionAfterOldStepStartsNewSeries(): void
    {
        $this->record(10.0, null, '-90 days');
        $this->record(9.0, null, '-60 days');
        $this->record(8.0, null, 'now');

        static::assertSame(9.0, $this->lowest());
    }

    public function testPriceIncreaseInterruptsSeries(): void
    {
        $this->record(10.0, null, '-40 days');
        $this->record(9.0, null, '-10 days');
        $this->record(9.5, null, '-5 days');
        $this->record(8.0, null, 'now');

        static::assertSame(9.0, $this->lowest());
    }

    public function testCrossedOutPriceWithoutReductionUsesPriceChargedSoFar(): void
    {
        $this->record(7.0, null, '-20 days');
        $this->record(10.0, null, '-10 days');
        $this->record(10.0, 15.0, '-1 day');

        static::assertSame(7.0, $this->lowest());
    }

    public function testNewPriceWithCrossedOutPriceUsesItsOwnPrice(): void
    {
        $this->record(8.0, 12.0, 'now');

        // No earlier price exists, so the price charged so far is the lowest one; there is no reduction.
        static::assertSame(8.0, $this->lowest());
    }

    public function testNoEntryWithoutRecordedPrice(): void
    {
        static::assertNull($this->provider->get(self::DETAIL, self::GROUP, 1, $this->now));
    }

    public function testSeedHistoryShorterThan30DaysGivesNoReference(): void
    {
        $this->record(10.0, null, '-10 days', true);
        $this->record(8.0, 12.0, 'now');

        static::assertNull($this->lowest());
    }

    public function testRemovedPriceIsNotAvailable(): void
    {
        $this->record(10.0, null, '-40 days');
        $this->record(null, null, 'now');

        static::assertNull($this->provider->get(self::DETAIL, self::GROUP, 1, $this->now));
    }

    public function testPreloadLoadsManyPricesWithOneQuery(): void
    {
        $this->record(10.0, null, '-40 days');
        $this->record(8.0, 12.0, 'now');
        $this->provider->preload([self::DETAIL, 987654322], [self::GROUP], $this->now);

        $this->connection->executeStatement('DELETE FROM s_nuevo5_price_history WHERE article_detail_id = ?', [self::DETAIL]);

        // Served from the request cache, not from the (now empty) table.
        static::assertSame(10.0, $this->lowest());
        static::assertNull($this->provider->get(987654322, self::GROUP, 1, $this->now));
    }

    public function testSynchronizerRecordsDirectWritesAndRemovals(): void
    {
        $row = $this->connection->fetchAssociative('SELECT articleID, articledetailsID FROM s_articles_prices LIMIT 1');
        if ($row === false) {
            static::markTestSkipped('No prices in the test database.');
        }
        $this->connection->executeStatement(
            'INSERT INTO s_articles_prices (articleID, articledetailsID, pricegroup, `from`, `to`, price, pseudoprice) VALUES (?, ?, ?, 4711, ?, 12.5, 0)',
            [$row['articleID'], $row['articledetailsID'], 'EK', 'beliebig']
        );
        $synchronizer = Shopware()->Container()->get(PriceHistorySynchronizer::class);
        $sql = 'SELECT price FROM s_nuevo5_price_history WHERE article_detail_id = ? AND customer_group_key = ? AND price_from = 4711 AND valid_until IS NULL';

        $synchronizer->sync();
        static::assertSame(12.5, (float) $this->connection->fetchOne($sql, [$row['articledetailsID'], 'EK']));

        $this->connection->executeStatement('UPDATE s_articles_prices SET price = 9.5 WHERE `from` = 4711 AND articledetailsID = ?', [$row['articledetailsID']]);
        $synchronizer->sync();
        static::assertSame(9.5, (float) $this->connection->fetchOne($sql, [$row['articledetailsID'], 'EK']));

        $this->connection->executeStatement('DELETE FROM s_articles_prices WHERE `from` = 4711 AND articledetailsID = ?', [$row['articledetailsID']]);
        $synchronizer->sync();
        static::assertNull($this->connection->fetchOne($sql, [$row['articledetailsID'], 'EK']) ?: null);
    }

    public function testCleanupDeletesOnlyRowsWithoutInfluence(): void
    {
        $this->record(5.0, null, '-100 days');
        $this->record(10.0, null, '-50 days');
        $this->record(8.0, null, '-1 day');

        $synchronizer = new PriceHistorySynchronizer($this->connection, $this->recorder);
        static::assertGreaterThanOrEqual(1, $synchronizer->cleanup($this->now));
        static::assertSame([10.0, 8.0], array_map(static fn (array $r): float => (float) $r['price'], $this->rows()));
    }

    public function testModelChangeIsRecorded(): void
    {
        $price = Shopware()->Models()->getRepository(Price::class)->findOneBy([]);
        if (!$price instanceof Price) {
            static::markTestSkipped('No prices in the test database.');
        }

        $group = $price->getCustomerGroup();
        static::assertNotNull($group);
        $newPrice = $price->getPrice() + 1.25;
        $price->setPrice($newPrice);
        Shopware()->Models()->flush($price);

        $stored = $this->connection->fetchOne(
            'SELECT price FROM s_nuevo5_price_history WHERE article_detail_id = ? AND customer_group_key = ? AND price_from = ? AND valid_until IS NULL',
            [$price->getDetail()->getId(), $group->getKey(), $price->getFrom()]
        );
        static::assertEqualsWithDelta($newPrice, (float) $stored, 0.00001);
    }

    private function record(?float $price, ?float $pseudo, string $when, bool $seed = false): bool
    {
        return $this->recorder->record(self::DETAIL, self::GROUP, 1, $price, $pseudo, $this->now->modify($when), $seed);
    }

    private function lowest(): ?float
    {
        $entry = $this->provider->get(self::DETAIL, self::GROUP, 1, $this->now);
        static::assertNotNull($entry);

        return $entry['lowest'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT * FROM s_nuevo5_price_history WHERE article_detail_id = ? ORDER BY valid_from, id',
            [self::DETAIL]
        );
    }
}
