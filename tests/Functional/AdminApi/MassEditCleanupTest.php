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

namespace Shopware\Tests\Functional\AdminApi;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Article\MassEditCleanupCronSubscriber;
use Nuevo5\AdminApi\Article\MassEditRunCleaner;
use Nuevo5\AdminApi\Controller\ArticleMassEditController;
use Nuevo5\Commands\MassEditCleanupCommand;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Deleting old runs of the mass editing after the retention period (C3c12, migration 3121).
 */
class MassEditCleanupTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const NOW = '2030-06-01 12:00:00';

    private Connection $connection;

    private MassEditRunCleaner $cleaner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->cleaner = $this->getContainer()->get(MassEditRunCleaner::class);
    }

    public function testDefaultRetentionAndCronJob(): void
    {
        static::assertSame(MassEditRunCleaner::DEFAULT_DAYS, $this->cleaner->retentionDays());
        static::assertTrue($this->getContainer()->get('events')->hasListeners(MassEditCleanupCronSubscriber::EVENT));
    }

    public function testDeletesOnlyOldFinishedRestoredAndOpenRuns(): void
    {
        $oldDone = $this->createRun('done', '-200 days', '-100 days');
        $oldRestored = $this->createRun('restored', '-200 days', '-91 days');
        $oldOpen = $this->createRun('open', '-95 days', null);
        $oldRestoring = $this->createRun('restoring', '-200 days', null);
        $recentDone = $this->createRun('done', '-200 days', '-89 days');
        $recentOpen = $this->createRun('open', '-10 days', null);

        $ids = array_column($this->cleaner->candidates(90, new DateTimeImmutable(self::NOW)), 'id');
        static::assertContains($oldDone, $ids);
        static::assertContains($oldRestored, $ids);
        static::assertContains($oldOpen, $ids);
        static::assertNotContains($oldRestoring, $ids);
        static::assertNotContains($recentDone, $ids);
        static::assertNotContains($recentOpen, $ids);
        // The dry run deletes nothing
        static::assertSame(6, $this->countRuns([$oldDone, $oldRestored, $oldOpen, $oldRestoring, $recentDone, $recentOpen]));

        $result = $this->cleaner->cleanup(90, new DateTimeImmutable(self::NOW));
        static::assertGreaterThanOrEqual(3, $result['deleted']);
        static::assertSame(0, $this->countRuns([$oldDone, $oldRestored, $oldOpen]));
        static::assertSame(3, $this->countRuns([$oldRestoring, $recentDone, $recentOpen]));
        static::assertSame(0, (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id IN (?, ?, ?)',
            [$oldDone, $oldRestored, $oldOpen]
        ));
        static::assertSame(2, (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ?',
            [$recentDone]
        ));
    }

    public function testZeroDaysDeletesNothing(): void
    {
        $old = $this->createRun('done', '-5000 days', '-5000 days');

        static::assertSame([], $this->cleaner->candidates(0, new DateTimeImmutable(self::NOW)));
        static::assertSame(0, $this->cleaner->cleanup(0, new DateTimeImmutable(self::NOW))['found']);
        static::assertSame(1, $this->countRuns([$old]));
    }

    public function testRunInWorkIsNotDeleted(): void
    {
        $busy = $this->createRun('done', '-200 days', '-200 days');
        // Another database session holds the lock of the run, as a request working on it
        $dbConfig = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($dbConfig);
        $other = Db::createPDO($dbConfig);
        $lock = ArticleMassEditController::LOCK_PREFIX . $busy;
        $statement = $other->prepare('SELECT GET_LOCK(' . \sprintf(ShopLock::NAME, '?') . ', 0)');
        static::assertNotFalse($statement);
        $statement->execute([$lock]);
        static::assertSame(1, (int) $statement->fetchColumn());
        try {
            $candidates = $this->cleaner->candidates(90, new DateTimeImmutable(self::NOW));
            $entry = array_values(array_filter($candidates, static fn (array $run): bool => $run['id'] === $busy));
            static::assertCount(1, $entry);
            static::assertTrue($entry[0]['busy']);

            $result = $this->cleaner->cleanup(90, new DateTimeImmutable(self::NOW));
            static::assertGreaterThanOrEqual(1, $result['busy']);
            static::assertSame(1, $this->countRuns([$busy]));
        } finally {
            $other->exec('DO RELEASE_LOCK(' . \sprintf(ShopLock::NAME, $other->quote($lock)) . ')');
            unset($other, $statement);
        }

        $this->cleaner->cleanup(90, new DateTimeImmutable(self::NOW));
        static::assertSame(0, $this->countRuns([$busy]));
    }

    public function testCommandIsADryRunWithoutForce(): void
    {
        $old = $this->createRun('done', '-400 days', '-400 days', true);
        $tester = new CommandTester($this->getContainer()->get(MassEditCleanupCommand::class));

        static::assertSame(0, $tester->execute(['--days' => '365']));
        static::assertStringContainsString('dry run', $tester->getDisplay());
        static::assertSame(1, $this->countRuns([$old]));

        static::assertSame(0, $tester->execute(['--days' => '0', '--force' => true]));
        static::assertSame(1, $this->countRuns([$old]));

        static::assertSame(2, $tester->execute(['--days' => 'x']));

        static::assertSame(0, $tester->execute(['--days' => '365', '--force' => true]));
        static::assertStringContainsString('deleted', $tester->getDisplay());
        static::assertSame(0, $this->countRuns([$old]));
    }

    /**
     * Run with two rows; the dates are relative to NOW (or to the real time with $realNow).
     */
    private function createRun(string $status, string $created, ?string $finished, bool $realNow = false): int
    {
        $now = $realNow ? new DateTimeImmutable() : new DateTimeImmutable(self::NOW);
        $this->connection->insert(ArticleMassEditController::RUNS, [
            'user_id' => null,
            'user_name' => 'Test',
            'created_at' => $now->modify($created)->format('Y-m-d H:i:s'),
            'finished_at' => $finished === null ? null : $now->modify($finished)->format('Y-m-d H:i:s'),
            'status' => $status,
            'source' => '{}',
            'operations' => '[]',
            'total' => 2,
        ]);
        $id = (int) $this->connection->lastInsertId();
        foreach ([0, 1] as $position) {
            $this->connection->insert(ArticleMassEditController::ITEMS, [
                'run_id' => $id,
                'position' => $position,
                'variant_id' => 1,
                'article_id' => 1,
                'state' => ArticleMassEditController::STATE_DONE,
                'backup' => '{}',
            ]);
        }

        return $id;
    }

    /**
     * @param list<int> $ids
     */
    private function countRuns(array $ids): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . ArticleMassEditController::RUNS . ' WHERE id IN (?)',
            [$ids],
            [ArrayParameterType::INTEGER]
        );
    }
}
