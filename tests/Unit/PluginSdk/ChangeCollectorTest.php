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

namespace Shopware\Tests\Unit\PluginSdk;

use DateTimeImmutable;
use Doctrine\DBAL\ConnectionException;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeOriginInfo;
use Nuevo5\PluginSdk\Event\ChangeOriginKind;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Event\StatusChange;
use Nuevo5\PluginSdk\Internal\ChangeSet;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Which changes count, and how several of them become one.
 */
class ChangeCollectorTest extends TestCase
{
    private ChangeWorld $world;

    protected function setUp(): void
    {
        $this->world = new ChangeWorld(['AcmeOne' => static function (EntityChange $change): void {
        }]);
    }

    public function testWithoutListenersNothingIsCollected(): void
    {
        $world = new ChangeWorld([]);
        static::assertFalse($world->collector->isActive());
        $world->collector->record(ChangedEntity::Article, ChangeType::Created, [1]);
        $world->collector->forNextLevel(static fn () => static::fail('Nobody listens.'));
        $world->connection->beginTransaction();
        $world->connection->commit();
        static::assertNull($world->collector->take());
    }

    public function testWithoutATransactionAChangeCountsAtOnce(): void
    {
        $this->article(ChangeType::Updated, 1, 'name');
        static::assertSame(['article updated 1 name'], $this->world->accepted());
        static::assertSame([], $this->world->accepted());
    }

    public function testChangesCountWithTheOutermostCommit(): void
    {
        $connection = $this->world->connection;
        $connection->beginTransaction();
        $this->article(ChangeType::Updated, 1, 'name');
        $connection->beginTransaction();
        $this->article(ChangeType::Updated, 2, 'name');
        $connection->commit();
        static::assertSame([], $this->world->accepted());
        $connection->commit();
        static::assertSame(['article updated 1,2 name'], $this->world->accepted());
    }

    public function testAnInnerRollbackDropsOnlyItsOwnChanges(): void
    {
        $connection = $this->world->connection;
        $connection->beginTransaction();
        $this->article(ChangeType::Updated, 1, 'name');
        $connection->beginTransaction();
        $connection->beginTransaction();
        $this->article(ChangeType::Updated, 2, 'name');
        $connection->commit();
        $connection->rollBack();
        $this->article(ChangeType::Updated, 3, 'name');
        $connection->commit();
        static::assertSame(['article updated 1,3 name'], $this->world->accepted());
    }

    public function testAnOuterRollbackDropsEverything(): void
    {
        $connection = $this->world->connection;
        $connection->beginTransaction();
        $connection->beginTransaction();
        $this->article(ChangeType::Updated, 1, 'name');
        $connection->commit();
        $connection->rollBack();
        static::assertSame([], $this->world->accepted());
        // The next transaction starts anew
        $connection->beginTransaction();
        $connection->commit();
        static::assertSame([], $this->world->accepted());
    }

    public function testAFailedCommitAndALostConnectionDropEverything(): void
    {
        $connection = $this->world->connection;
        $connection->beginTransaction();
        $this->article(ChangeType::Updated, 1, 'name');
        $this->world->driver->commitFails = true;
        try {
            $connection->commit();
            static::fail('The commit has to fail.');
        } catch (RuntimeException) {
        }
        static::assertSame([], $this->world->accepted());

        $this->world->driver->commitFails = false;
        $connection->close();
        $connection->beginTransaction();
        $this->article(ChangeType::Updated, 2, 'name');
        $connection->close();
        $this->article(ChangeType::Updated, 3, 'name');
        static::assertSame(['article updated 3 name'], $this->world->accepted());
    }

    public function testATransactionThatCanOnlyBeRolledBackStaysOpen(): void
    {
        $connection = $this->world->connection;
        $connection->beginTransaction();
        $connection->setRollbackOnly();
        try {
            $connection->commit();
            static::fail('The commit has to fail.');
        } catch (ConnectionException) {
        }
        $this->article(ChangeType::Updated, 1, 'name');
        static::assertSame([], $this->world->accepted());
        $connection->rollBack();
        static::assertSame([], $this->world->accepted());
    }

    /**
     * Doctrine dispatches onFlush before it begins the transaction.
     */
    public function testChangesOfAFlushBelongToItsTransaction(): void
    {
        $collector = $this->world->collector;
        $connection = $this->world->connection;
        $collector->forNextLevel(fn () => $this->article(ChangeType::Updated, 1, 'name'));
        $connection->beginTransaction();
        $connection->rollBack();
        static::assertSame([], $this->world->accepted());

        // A flush without changes begins no transaction
        $collector->forNextLevel(fn () => $this->article(ChangeType::Deleted, 4));
        $collector->noNextLevel();
        $connection->beginTransaction();
        $connection->commit();
        static::assertSame([], $this->world->accepted());

        // One that fails before its transaction is replaced by the next one
        $collector->forNextLevel(fn () => $this->article(ChangeType::Updated, 2, 'name'));
        $collector->forNextLevel(fn () => $this->article(ChangeType::Updated, 3, 'name'));
        $connection->beginTransaction();
        $connection->commit();
        $connection->beginTransaction();
        $connection->commit();
        static::assertSame(['article updated 3 name'], $this->world->accepted());
    }

    public function testAGroupHoldsBackCommittedChangesAlsoAfterAnException(): void
    {
        $during = null;
        try {
            $this->world->collector->group(function () use (&$during): void {
                $this->world->connection->beginTransaction();
                $this->world->collector->record(ChangedEntity::Order, ChangeType::Updated, [5], ['attribute']);
                $this->world->connection->commit();
                $this->world->collector->group(fn () => $this->world->collector->record(ChangedEntity::Order, ChangeType::Created, [5]));
                $during = $this->world->accepted();
                throw new RuntimeException('The mail server is away.');
            });
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }
        static::assertSame('The mail server is away.', $message);
        static::assertSame([], $during);
        static::assertSame(['order created 5'], $this->world->accepted());
    }

    public function testSeveralChangesOfARecordBecomeOne(): void
    {
        $this->article(ChangeType::Created, 1);
        $this->article(ChangeType::Updated, 1, 'name');
        $this->article(ChangeType::Created, 2);
        $this->article(ChangeType::Deleted, 2);
        $this->article(ChangeType::Updated, 2, 'name');
        $this->article(ChangeType::Updated, 3, 'name');
        $this->article(ChangeType::Updated, 3, 'images');
        $this->article(ChangeType::Updated, 3, 'name');
        $this->article(ChangeType::Updated, 4, 'name');
        $this->article(ChangeType::Deleted, 4);
        $this->article(ChangeType::Deleted, 5);
        $this->article(ChangeType::Updated, 5, 'images');
        $this->article(ChangeType::Deleted, 6);
        $this->article(ChangeType::Created, 6);
        // Fields that are not known stay unknown
        $this->article(ChangeType::Updated, 7);
        $this->article(ChangeType::Updated, 7, 'name');
        static::assertSame(['article created 1', 'article updated 3 images,name', 'article updated 6,7', 'article deleted 4,5'], $this->world->accepted());
    }

    public function testTheStatusGoesFromTheFirstOldToTheLastNewValue(): void
    {
        foreach ([new StatusChange(0, 1), new StatusChange(null, null, 17, 12), new StatusChange(1, 2)] as $status) {
            $this->world->collector->record(ChangedEntity::Order, ChangeType::Updated, [5], ['x'], $status);
        }
        $this->world->collector->record(ChangedEntity::Order, ChangeType::Updated, [6], ['x'], new StatusChange(0, 1));
        static::assertSame(['order updated 5 x [0,2,17,12]', 'order updated 6 x [0,1,null,null]'], $this->world->accepted());
    }

    public function testManyRecordsAreSplitAndLoseTheNamesOfTheirFields(): void
    {
        $this->world->collector->record(ChangedEntity::Variant, ChangeType::Updated, range(1, 201), ['prices']);
        $changes = $this->world->accepted();
        static::assertCount(3, $changes);
        static::assertSame('variant updated 201 prices', $changes[2]);

        $this->world->collector->record(ChangedEntity::Variant, ChangeType::Updated, range(1, ChangeSet::MAX_DETAILED + 1), ['prices']);
        $this->article(ChangeType::Updated, 1, 'name');
        $changes = $this->world->accepted();
        static::assertCount(52, $changes);
        static::assertSame('variant updated ' . implode(',', range(1, 100)), $changes[0]);
        static::assertSame('article updated 1', $changes[51]);
    }

    public function testChangesOfDifferentOriginsStayApart(): void
    {
        $token = new ChangeOriginInfo(ChangeOriginKind::Token, 'ERP', 3);
        $this->article(ChangeType::Updated, 1, 'name');
        $this->world->origins->during($token, fn () => $this->article(ChangeType::Updated, 1, 'images'));
        $changes = $this->world->collector->take()?->changes(new DateTimeImmutable()) ?? [];
        static::assertCount(2, $changes);
        static::assertSame(ChangeOriginKind::Console, $changes[0]->origin->kind);
        static::assertSame($token, $changes[1]->origin);
    }

    private function article(ChangeType $type, int $id, string ...$fields): void
    {
        $this->world->collector->record(ChangedEntity::Article, $type, [$id], array_values($fields));
    }
}
