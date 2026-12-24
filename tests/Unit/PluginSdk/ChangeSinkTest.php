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

use Closure;
use DateTimeImmutable;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Internal\ChangeSet;
use Nuevo5\PluginSdk\Internal\ChangeSink;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The webhooks get changes within the transaction that saves them, each one once.
 */
class ChangeSinkTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $written = [];

    private bool $active = true;

    private bool $fails = false;

    private ChangeWorld $world;

    protected function setUp(): void
    {
        $this->world = new ChangeWorld([], $this->sink());
    }

    public function testRightBeforeTheOutermostCommit(): void
    {
        $connection = $this->world->connection;
        $connection->beginTransaction();
        $this->change(1);
        $connection->beginTransaction();
        $this->change(2);
        $connection->commit();
        static::assertSame([], $this->written);
        $connection->commit();
        static::assertSame(['[1] article updated 1,2 name'], $this->written, 'the transaction was still open');
        static::assertNull($this->world->collector->take(), 'nobody else listens');
    }

    public function testARollbackLeavesNothing(): void
    {
        $connection = $this->world->connection;
        $connection->beginTransaction();
        $this->change(1);
        $connection->rollBack();
        $connection->beginTransaction();
        $connection->commit();
        static::assertSame([], $this->written);
    }

    public function testWithoutATransactionAtOnce(): void
    {
        $this->change(1);
        static::assertSame(['[0] article updated 1 name'], $this->written);
    }

    public function testAGroupFollowsAtItsEnd(): void
    {
        $this->world->collector->group(function (): void {
            $this->world->connection->beginTransaction();
            $this->change(1);
            $this->world->connection->commit();
            $this->change(2);
            static::assertSame([], $this->written);
        });
        static::assertSame(['[0] article updated 1,2 name'], $this->written);
    }

    public function testAnUnfinishedGroupIsWrittenWhenPhpEnds(): void
    {
        $this->world->collector->group(function (): void {
            $this->change(1);
            $this->world->collector->take(true);
            static::assertSame(['[0] article updated 1 name'], $this->written);
        });
    }

    public function testListenersHearOfItAsWell(): void
    {
        $this->world = new ChangeWorld(['AcmeOne' => static function (): void {
        }], $this->sink());
        $this->world->connection->beginTransaction();
        $this->change(1);
        $this->world->connection->commit();
        static::assertSame(['[1] article updated 1 name'], $this->written);
        static::assertSame(['article updated 1 name'], $this->world->accepted());
    }

    public function testAFailureStopsTheCommit(): void
    {
        $this->fails = true;
        $this->world->connection->beginTransaction();
        $this->change(1);
        try {
            $this->world->connection->commit();
            static::fail('The commit must fail.');
        } catch (RuntimeException $exception) {
            static::assertSame('deadlock', $exception->getMessage());
        }
        static::assertTrue($this->world->connection->isTransactionActive());
        $this->world->connection->rollBack();
        $this->fails = false;
        $this->world->connection->beginTransaction();
        $this->world->connection->commit();
        static::assertSame([], $this->written);
    }

    public function testNothingIsCollectedWithoutWebhooks(): void
    {
        $this->active = false;
        static::assertTrue($this->world->collector->mayBeActive());
        static::assertFalse($this->world->collector->isActive());
        $this->change(1);
        static::assertSame([], $this->written);
        static::assertFalse((new ChangeWorld([]))->collector->mayBeActive());
    }

    private function change(int $id): void
    {
        $this->world->collector->record(ChangedEntity::Article, ChangeType::Updated, [$id], ['name']);
    }

    private function sink(): ChangeSink
    {
        $active = fn (): bool => $this->active;
        $write = function (ChangeSet $changes): void {
            if ($this->fails) {
                throw new RuntimeException('deadlock');
            }
            foreach ($changes->changes(new DateTimeImmutable()) as $change) {
                $this->written[] = '[' . $this->world->connection->getTransactionNestingLevel() . '] ' . ChangeWorld::line($change);
            }
        };

        return new class($active, $write) implements ChangeSink {
            /**
             * @param Closure(): bool          $active
             * @param Closure(ChangeSet): void $write
             */
            public function __construct(private readonly Closure $active, private readonly Closure $write)
            {
            }

            public function isActive(): bool
            {
                return ($this->active)();
            }

            public function write(ChangeSet $changes): void
            {
                ($this->write)($changes);
            }
        };
    }
}
