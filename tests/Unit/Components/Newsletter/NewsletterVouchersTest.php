<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Unit\Components\Newsletter;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Exception;
use Nuevo5\Components\Newsletter\NewsletterVouchers;
use PHPUnit\Framework\TestCase;

class NewsletterVouchersTest extends TestCase
{
    /**
     * Two newsletters find the same free code; the other one is faster.
     */
    public function testCodeTakenInTheMeantimeIsNotUsed(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::exactly(2))->method('fetchAssociative')->willReturnOnConsecutiveCalls(['id' => 7, 'code' => 'A'], ['id' => 9, 'code' => 'B']);
        $connection->expects(static::exactly(2))->method('executeStatement')->willReturnOnConsecutiveCalls(0, 1);
        static::assertSame('B', (new NewsletterVouchers($connection))->draw(5));
    }

    public function testNoCodeLeft(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn(false);
        $connection->expects(static::never())->method('executeStatement');
        static::assertNull((new NewsletterVouchers($connection))->draw(5));
    }

    public function testConflictInTheDatabaseIsTriedAgain(): void
    {
        $calls = 0;
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturnCallback(static function () use (&$calls): array {
            if (++$calls < 3) {
                throw self::deadlock();
            }

            return ['id' => 7, 'code' => 'A'];
        });
        $connection->method('executeStatement')->willReturn(1);
        static::assertSame('A', (new NewsletterVouchers($connection))->draw(5));
        static::assertSame(3, $calls);
    }

    public function testConflictInsideATransactionIsNotTriedAgain(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(static::once())->method('fetchAssociative')->willThrowException(self::deadlock());
        $this->expectException(DeadlockException::class);
        (new NewsletterVouchers($connection))->draw(5);
    }

    public function testDayOfSending(): void
    {
        static::assertSame('2099-05-01', NewsletterVouchers::day('2099-05-01 08:00:00'));
        static::assertSame(date('Y-m-d'), NewsletterVouchers::day('2026-01-01 08:00:00'));
        static::assertSame(date('Y-m-d'), NewsletterVouchers::day(null));
    }

    private static function deadlock(): DeadlockException
    {
        return new DeadlockException(new class('Deadlock') extends Exception implements DriverException {
            public function getSQLState(): string
            {
                return '40001';
            }
        }, null);
    }
}
