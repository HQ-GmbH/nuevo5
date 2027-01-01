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

namespace Shopware\Tests\Unit\Math;

use Nuevo5\Math\Cents;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CentsTest extends TestCase
{
    public function testAmountsHaveWholeCents(): void
    {
        static::assertSame(-45.61, Cents::round(-45.606));
        static::assertSame(1.01, Cents::round(1.005));
        static::assertSame('0', (string) Cents::round(-0.001), 'never -0');
        static::assertSame(-38.33, Cents::net(-45.61, 19.0));
        static::assertSame(10.0, Cents::net(10.0, 0.0));
    }

    /**
     * @return iterable<string, array{mixed, mixed, bool}>
     */
    public static function amounts(): iterable
    {
        yield 'text of a form' => [8.9, '8.9', true];
        yield 'whole number' => [10.0, 10, true];
        yield 'shown rounded' => [-45.606, -45.61, true];
        yield 'another amount' => [8.9, 8.91, false];
        yield 'nothing stored' => [null, 0.0, false];
        yield 'nothing at all' => [null, null, true];
        yield 'no number' => [8.9, '', false];
    }

    #[DataProvider('amounts')]
    public function testSameAmount(mixed $stored, mixed $given, bool $same): void
    {
        static::assertSame($same, Cents::same($stored, $given));
    }
}
