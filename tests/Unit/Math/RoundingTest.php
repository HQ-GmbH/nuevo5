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

use Generator;
use Nuevo5\Math\Rounding;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Rounding gives the results of round() and number_format() on PHP 8.3 on every supported PHP version.
 * The expected values were determined with PHP 8.3.
 */
class RoundingTest extends TestCase
{
    #[DataProvider('amountProvider')]
    public function testRoundGivesTheResultsOfPhp83(float $value, int $precision, float $expected): void
    {
        static::assertSame($expected, Rounding::round($value, $precision));
    }

    /**
     * Computed amounts that PHP 8.4 and 8.5 round down without pre-rounding, and plain values.
     *
     * @return Generator<string, array{float, int, float}>
     */
    public static function amountProvider(): Generator
    {
        // Net price of 19.95 gross with 20 % tax (tests/Functional/Models/Document/OrderTest::testCreateInvoice)
        yield '19.95 / 120 * 100' => [19.95 / 120 * 100, 2, 16.63];
        yield '2.01 / 120 * 100' => [2.01 / 120 * 100, 2, 1.68];
        yield '2.07 / 120 * 100' => [2.07 / 120 * 100, 2, 1.73];
        yield '3.09 / 120 * 100' => [3.09 / 120 * 100, 2, 2.58];
        yield '2.5 * 1.19' => [2.5 * 1.19, 2, 2.98];
        yield '4.5 * 1.19' => [4.5 * 1.19, 2, 5.36];
        yield '6.5 * 1.19' => [6.5 * 1.19, 2, 7.74];
        yield 'negative -19.95 / 120 * 100' => [-19.95 / 120 * 100, 2, -16.63];
        yield 'voucher -4.9875' => [-4.9875, 2, -4.99];
        yield 'literal 2.675' => [2.675, 2, 2.68];
        yield 'literal 1.005' => [1.005, 2, 1.01];
        yield 'three decimals' => [19.95 / 119 * 100, 3, 16.765];
        yield 'precision 0' => [2.5, 0, 3.0];
        yield 'precision 0 negative' => [-2.5, 0, -3.0];
        yield 'already rounded' => [16.63, 2, 16.63];
        yield 'zero' => [0.0, 2, 0.0];
        yield 'large amount' => [123456789.125, 2, 123456789.13];
        yield 'negative precision' => [1234.5, -2, 1200.0];
    }

    public function testRoundAcceptsIntAndNull(): void
    {
        static::assertSame(5.0, Rounding::round(5, 2));
        static::assertSame(0.0, Rounding::round(null, 2));
    }

    public function testRoundFollowsPhp84WhereRoundOfPhp83WasWrong(): void
    {
        // PHP 8.3 returned 1.0 here (pre-rounding of 0.49999999999999994 to 0.5).
        if (\PHP_VERSION_ID < 80400) {
            static::assertSame(1.0, Rounding::round(0.49999999999999994));
        } else {
            static::assertSame(0.0, Rounding::round(0.49999999999999994));
        }
    }

    public function testNumberFormatGivesTheResultsOfPhp83(): void
    {
        static::assertSame('16,63', Rounding::numberFormat(19.95 / 120 * 100, 2, ',', '.'));
        static::assertSame('1.234.567,89', Rounding::numberFormat(1234567.885, 2, ',', '.'));
        static::assertSame('16.625', Rounding::numberFormat(19.95 / 120 * 100, 3, '.', ''));
        static::assertSame('17', Rounding::numberFormat(16.5));
        static::assertSame('0.00', Rounding::numberFormat(null, 2));
    }
}
