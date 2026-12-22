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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Voucher\CodePattern;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VoucherCodePatternTest extends TestCase
{
    #[DataProvider('patterns')]
    public function testCodesFollowThePattern(?string $pattern, string $expected, float $possibilities): void
    {
        $checked = CodePattern::parse($pattern);

        static::assertNotNull($checked);
        static::assertSame($possibilities, $checked->possibilities());
        for ($index = 0; $index < 50; ++$index) {
            static::assertMatchesRegularExpression($expected, $checked->random());
        }
    }

    /**
     * @return iterable<string, array{0: string|null, 1: string, 2: float}>
     */
    public static function patterns(): iterable
    {
        yield 'none' => [null, '/^[A-HJ-NP-Z2-9]{10}$/D', 32.0 ** 10];
        yield 'empty' => ['', '/^[A-HJ-NP-Z2-9]{10}$/D', 32.0 ** 10];
        yield 'mixed' => ['Sun-%s%d/%S%D', '/^Sun-[A-Z][0-9]\/[A-Z][0-9]$/D', 67600.0];
        yield 'longest' => [str_repeat('x', 99) . '%d', '/^x{99}[0-9]$/D', 10.0];
    }

    #[DataProvider('invalidPatterns')]
    public function testRefusesOtherPatterns(string $pattern): void
    {
        static::assertNull(CodePattern::parse($pattern));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function invalidPatterns(): iterable
    {
        yield 'nothing random' => ['SUMMER'];
        yield 'space' => ['A %d%d%d'];
        yield 'umlaut' => ['Ü%d%d%d'];
        yield 'other placeholder' => ['%x%d%d'];
        yield 'markup' => ['<b>%d%d'];
        yield 'too long' => [str_repeat('%d', 101)];
    }

    public function testNeedsManyMorePossibilitiesThanCodes(): void
    {
        $pattern = CodePattern::parse('%d%d%d%d%d');

        static::assertNotNull($pattern);
        static::assertTrue($pattern->isEnoughFor(10));
        static::assertFalse($pattern->isEnoughFor(11));
    }

    public function testCodesDiffer(): void
    {
        $pattern = CodePattern::parse(null);
        static::assertNotNull($pattern);
        $codes = [];
        for ($index = 0; $index < 1000; ++$index) {
            $codes[$pattern->random()] = true;
        }
        static::assertCount(1000, $codes);
    }
}
