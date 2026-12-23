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

use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeOrigin;
use Nuevo5\PluginSdk\Event\ChangeRecorder;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Event\StatusChange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Delivery to the listeners: loops, errors and the end of PHP.
 */
class ChangeDispatcherTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $heard = [];

    public function testAnErrorStopsNeitherTheOthersNorTheCaller(): void
    {
        $world = new ChangeWorld([
            'AcmeBroken' => static fn (EntityChange $change) => throw new RuntimeException('Broken.'),
            'AcmeFine' => $this->hear('fine'),
        ]);
        for ($id = 1; $id <= 5; ++$id) {
            $world->collector->record(ChangedEntity::cases()[$id], ChangeType::Updated, [$id], ['x']);
        }
        $world->dispatcher->deliver();
        static::assertCount(5, $this->heard);
        // Three errors, then it gets no more
        static::assertCount(4, $world->log);
        static::assertSame('AcmeBroken Plugin SDK: a change listener failed.', $world->log[0]);
        static::assertStringContainsString('failed several times', $world->log[3]);
        static::assertFalse($world->dispatcher->isRunning());
    }

    public function testAListenerThatCannotBeCreatedOnlyLosesItself(): void
    {
        $heard = [];
        $world = new ChangeWorld([
            'AcmeBroken' => new RuntimeException('Broken.'),
            'AcmeWorks' => static function (EntityChange $change) use (&$heard): void {
                $heard[] = ChangeWorld::line($change);
            },
        ]);
        $world->collector->record(ChangedEntity::Article, ChangeType::Updated, [1], ['name']);
        $world->dispatcher->deliver();

        static::assertSame(['article updated 1 name'], $heard);
        static::assertCount(1, $world->log);
        static::assertStringStartsWith('AcmeBroken Plugin AcmeBroken: ', $world->log[0]);
    }

    public function testAPluginDoesNotHearOfItsOwnChanges(): void
    {
        $world = new ChangeWorld([
            'AcmeOne' => function (EntityChange $change, ChangeWorld $world): void {
                $this->heard[] = 'one ' . ChangeWorld::line($change);
                // @phpstan-ignore method.internal
                (new ChangeRecorder($world->collector))->record(ChangedEntity::Customer, ChangeType::Updated, [9], ['email']);
            },
            'AcmeTwo' => $this->hear('two'),
        ]);
        // @phpstan-ignore method.internal
        (new ChangeOrigin($world->origins))->run('AcmeTwo', static fn () => $world->collector->record(ChangedEntity::Article, ChangeType::Created, [1]));
        $world->dispatcher->deliver();
        static::assertSame(['one article created 1', 'two customer updated 9 email'], $this->heard);
        static::assertSame([], $world->log);
    }

    public function testTwoPluginsThatReactToEachOtherComeToAnEnd(): void
    {
        $reply = function (EntityChange $change, ChangeWorld $world): void {
            $this->heard[] = $change->origin->name;
            $world->collector->record(ChangedEntity::Article, ChangeType::Updated, $change->ids, ['name']);
        };
        $world = new ChangeWorld(['AcmeOne' => $reply, 'AcmeTwo' => $reply]);
        $world->collector->record(ChangedEntity::Article, ChangeType::Updated, [1], ['name']);
        $world->dispatcher->deliver();
        static::assertSame(['', '', 'AcmeTwo', 'AcmeOne', 'AcmeTwo', 'AcmeOne'], $this->heard);
        static::assertCount(1, $world->log);
        static::assertStringContainsString('keep reacting', $world->log[0]);

        // The next delivery starts anew
        $this->heard = [];
        $world->collector->record(ChangedEntity::Article, ChangeType::Updated, [1], ['name']);
        $world->dispatcher->deliver();
        static::assertCount(6, $this->heard);
    }

    public function testATransactionLeftOpenIsRolledBack(): void
    {
        $world = new ChangeWorld([
            'AcmeOpen' => static function (EntityChange $change, ChangeWorld $world): void {
                $world->connection->beginTransaction();
                $world->collector->record(ChangedEntity::Article, ChangeType::Deleted, [2]);
            },
            'AcmeFine' => $this->hear('fine'),
        ]);
        $world->collector->record(ChangedEntity::Article, ChangeType::Updated, [1], ['name']);
        $world->dispatcher->deliver();
        static::assertFalse($world->connection->isTransactionActive());
        static::assertSame(['fine article updated 1 name'], $this->heard);
        static::assertSame(['AcmeOpen Plugin SDK: a change listener left a transaction open. It is rolled back.'], $world->log);
    }

    /**
     * What a listener saves would be lost together with the transaction.
     */
    public function testNothingIsDeliveredWithinATransactionOfTheShop(): void
    {
        $world = new ChangeWorld(['AcmeOne' => $this->hear('one')]);
        $world->collector->record(ChangedEntity::Article, ChangeType::Updated, [1], ['name']);
        $world->connection->beginTransaction();
        $world->dispatcher->deliver();
        static::assertSame([], $this->heard);
        $world->connection->rollBack();
        $world->dispatcher->deliver();
        static::assertSame(['one article updated 1 name'], $this->heard);
    }

    public function testCancelledOrdersAreNotReported(): void
    {
        $world = new ChangeWorld(['AcmeOne' => $this->hear('one')]);
        // The database knows order 2 as a real one
        $world->driver->rows = [2];
        $world->collector->record(ChangedEntity::Order, ChangeType::Updated, [1, 2], ['details']);
        $world->collector->record(ChangedEntity::Order, ChangeType::Updated, [3], ['orderStatus'], new StatusChange(0, -1));
        $world->collector->record(ChangedEntity::Order, ChangeType::Deleted, [4]);
        $world->dispatcher->deliver();
        static::assertSame(['one order updated 3 orderStatus [0,-1,null,null]', 'one order updated 2 details', 'one order deleted 4'], $this->heard);

        $world->collector->record(ChangedEntity::Order, ChangeType::Updated, [1], ['details']);
        $world->dispatcher->deliver();
        static::assertCount(3, $this->heard);
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideEnds')]
    public function testNothingIsLostIfPhpEndsInTheMiddle(string $case, array $expected): void
    {
        $process = new Process([\PHP_BINARY, __DIR__ . '/_files/exit.php', $case]);
        $process->run();
        static::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
        static::assertSame($expected, explode("\n", trim($process->getOutput())));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideEnds(): iterable
    {
        yield 'request' => ['request', ['answer', 'one article updated 1 name', 'two article updated 1 name']];
        yield 'open transaction' => ['transaction', ['answer', 'one article updated 1 name', 'two article updated 1 name']];
        yield 'checkout' => ['group', ['answer', 'one order created 5', 'two order created 5']];
        yield 'listener' => ['listener', [
            'one ends',
            'two article updated 1 name',
            'two customer updated 2 email',
            'log AcmeOne Plugin SDK: a change listener ended PHP. It gets no further changes of this delivery.',
        ]];
    }

    /**
     * @return callable(EntityChange, ChangeWorld): void
     */
    private function hear(string $name): callable
    {
        return function (EntityChange $change) use ($name): void {
            $this->heard[] = $name . ' ' . ChangeWorld::line($change);
        };
    }
}
