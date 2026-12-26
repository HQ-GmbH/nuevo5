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

namespace Shopware\Tests\Unit\Components\Log;

use DateTime;
use DateTimeImmutable;
use Monolog\Level;
use Monolog\Processor\IntrospectionProcessor;
use Nuevo5\Components\Log\LogRecordFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Log records of Monolog 1/2 (arrays) for plugins that call a processor directly.
 */
class LogRecordFactoryTest extends TestCase
{
    public function testValuesAreKept(): void
    {
        $record = LogRecordFactory::fromArray([
            'message' => 'a', 'context' => ['b' => 1], 'level' => 400, 'level_name' => 'ERROR', 'channel' => 'plugin',
            'datetime' => new DateTime('2026-12-24 10:00:00'), 'extra' => ['c' => 2], 'own' => 3,
        ])->toArray();

        static::assertInstanceOf(DateTimeImmutable::class, $record['datetime']);
        static::assertSame('2026-12-24 10:00:00', $record['datetime']->format('Y-m-d H:i:s'));
        unset($record['datetime']);
        static::assertEquals(['message' => 'a', 'context' => ['b' => 1], 'level' => 400, 'level_name' => 'ERROR', 'channel' => 'plugin', 'extra' => ['c' => 2]], $record);
    }

    #[DataProvider('levelProvider')]
    public function testLevel(mixed $level, Level $expected): void
    {
        static::assertSame($expected, LogRecordFactory::fromArray(['level' => $level])->level);
    }

    /**
     * @return iterable<string, array{mixed, Level}>
     */
    public static function levelProvider(): iterable
    {
        yield 'number' => [300, Level::Warning];
        yield 'number as text' => ['300', Level::Warning];
        yield 'name' => ['critical', Level::Critical];
        yield 'object' => [Level::Notice, Level::Notice];
        yield 'missing' => [null, Level::Debug];
        yield 'unknown number' => [7, Level::Debug];
        yield 'unknown name' => ['loud', Level::Debug];
    }

    /**
     * The processor reads the place of the call from the stack: the converted call must not add an entry.
     */
    public function testIntrospectionFindsTheSamePlace(): void
    {
        $processor = new IntrospectionProcessor();
        $direct = $processor->__invoke(LogRecordFactory::fromArray([]));
        $converted = $processor->__invoke(LogRecordFactory::fromArray([]))->toArray();

        static::assertSame($direct->extra['function'], $converted['extra']['function']);
        static::assertSame($direct->extra['class'], $converted['extra']['class']);
    }
}
