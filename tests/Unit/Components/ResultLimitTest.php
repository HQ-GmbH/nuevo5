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

namespace Shopware\Tests\Unit\Components;

use Doctrine\Deprecations\Deprecation;
use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Components\ResultLimit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use TypeError;

class ResultLimitTest extends TestCase
{
    private const LINK = BridgeDeprecation::DOCUMENTATION . '#test-result-limit';

    /**
     * @return iterable<string, array{mixed, int|null}>
     */
    public static function convertibleProvider(): iterable
    {
        yield 'numeric string' => ['25', 25];
        yield 'zero as string' => ['0', 0];
        yield 'negative string' => ['-1', -1];
        yield 'whitespace' => [' 10 ', 10];
        yield 'integral float string' => ['20.0', 20];
        yield 'exponent' => ['1e2', 100];
        yield 'integral float' => [30.0, 30];
    }

    #[DataProvider('convertibleProvider')]
    public function testNumericValuesAreConvertedAndReported(mixed $value, ?int $expected): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0;

        static::assertSame($expected, ResultLimit::normalize($value, 'test-result-limit', 'QueryBuilder::setMaxResults', true));
        static::assertSame($before + 1, Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0);
    }

    public function testIntegersAndAllowedNullPassWithoutDeprecation(): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0;

        static::assertSame(5, ResultLimit::normalize(5, 'test-result-limit', 'QueryBuilder::setFirstResult', false));
        static::assertNull(ResultLimit::normalize(null, 'test-result-limit', 'QueryBuilder::setMaxResults', true));
        static::assertSame($before, Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0);
    }

    public function testNullBecomesZeroIfNotAllowed(): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0;

        static::assertSame(0, ResultLimit::normalize(null, 'test-result-limit', 'QueryBuilder::setFirstResult', false));
        static::assertSame($before + 1, Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'text' => ['abc'];
        yield 'empty string' => [''];
        yield 'fraction' => ['2.5'];
        yield 'float with fraction' => [2.5];
        yield 'infinite' => [\INF];
        yield 'bool' => [true];
        yield 'array' => [[1]];
        yield 'object' => [new stdClass()];
    }

    #[DataProvider('invalidProvider')]
    public function testOtherValuesFailLikeDoctrine(mixed $value): void
    {
        $this->expectException(TypeError::class);
        $this->expectExceptionMessage('QueryBuilder::setMaxResults(): Argument #1 must be of type ?int');

        ResultLimit::normalize($value, 'test-result-limit', 'QueryBuilder::setMaxResults', true);
    }

    public function testToNullableInt(): void
    {
        static::assertNull(ResultLimit::toNullableInt(null));
        static::assertNull(ResultLimit::toNullableInt(''));
        static::assertSame(25, ResultLimit::toNullableInt('25'));
        static::assertSame(0, ResultLimit::toNullableInt('0'));
        static::assertSame(7, ResultLimit::toNullableInt(7));
    }

    public function testPage(): void
    {
        $pages = [[1, '1'], [25, '25'], [1, null], [1, '0'], [1, '-5'], [1, 'abc'], [1, ['2']], [7, '7abc']];
        foreach ($pages as [$expected, $value]) {
            static::assertSame($expected, ResultLimit::page($value, 12));
        }
        foreach ([1, 12, 1000] as $perPage) {
            static::assertLessThanOrEqual(ResultLimit::MAX_OFFSET, ResultLimit::page(PHP_INT_MAX, $perPage) * $perPage);
            static::assertSame(1000000, ResultLimit::page('1000000', $perPage));
        }
        static::assertSame(3, ResultLimit::page(3, 0));
    }
}
