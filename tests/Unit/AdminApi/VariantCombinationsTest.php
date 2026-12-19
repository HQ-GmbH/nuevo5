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

use Nuevo5\AdminApi\Article\VariantCombinations;
use Nuevo5\AdminApi\Article\VariantCopier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Generating variants (C3c6): combinations in the order of the Ext JS module, dependencies, price variations and
 * order numbers.
 */
class VariantCombinationsTest extends TestCase
{
    public function testCountIsTheCrossProduct(): void
    {
        static::assertSame(0, VariantCombinations::count([]));
        static::assertSame(0, VariantCombinations::count([[1, 2], []]));
        static::assertSame(6, VariantCombinations::count([[1, 2], [3, 4, 5]]));
        static::assertSame(PHP_INT_MAX, VariantCombinations::count(array_fill(0, 70, [1, 2, 3, 4])));
    }

    public function testCombinationsChangeTheLastGroupFastest(): void
    {
        $groups = [[1, 2], [3, 4, 5]];
        $all = [];
        for ($index = 0; $index < VariantCombinations::count($groups); ++$index) {
            $all[] = VariantCombinations::at($groups, $index);
        }

        static::assertSame([[1, 3], [1, 4], [1, 5], [2, 3], [2, 4], [2, 5]], $all);
    }

    public function testDependenciesExcludeCombinationsWithBothOptions(): void
    {
        $dependencies = [['parentId' => 1, 'childId' => 4]];

        static::assertTrue(VariantCombinations::excluded([1, 4], $dependencies));
        static::assertTrue(VariantCombinations::excluded([4, 9, 1], $dependencies));
        static::assertFalse(VariantCombinations::excluded([1, 3], $dependencies));
        static::assertFalse(VariantCombinations::excluded([2, 4], []));
    }

    public function testSurchargeAddsMatchingPriceVariationsNet(): void
    {
        $variations = [
            ['options' => [1], 'variation' => 10.0, 'isGross' => false],
            ['options' => [1, 4], 'variation' => 11.9, 'isGross' => true],
            ['options' => [2], 'variation' => 5.0, 'isGross' => false],
        ];

        static::assertEqualsWithDelta(20.0, VariantCombinations::surcharge([1, 4], $variations, 19.0), 0.000001);
        static::assertEqualsWithDelta(10.0, VariantCombinations::surcharge([1, 3], $variations, 19.0), 0.000001);
        static::assertSame(0.0, VariantCombinations::surcharge([3], $variations, 19.0));
    }

    public function testPriceIsAtLeastOneCent(): void
    {
        static::assertSame(15.0, VariantCombinations::price(10.0, 5.0));
        static::assertSame(0.01, VariantCombinations::price(10.0, -20.0));
    }

    /**
     * @param list<string>|null $commands
     */
    #[DataProvider('patterns')]
    public function testParsePattern(string $pattern, ?array $commands): void
    {
        static::assertSame($commands, VariantCombinations::parsePattern($pattern));
    }

    /**
     * @return iterable<string, array{string, list<string>|null}>
     */
    public static function patterns(): iterable
    {
        yield 'default' => ['{mainDetail.number}.{n}', ['mainDetail.number', 'n']];
        yield 'options' => ['{mainDetail.number}-{options.name}', ['mainDetail.number', 'options.name']];
        yield 'no command' => ['SW10000', null];
        yield 'unknown command' => ['{mainDetail.number}.{article.name}', null];
    }

    public function testNumberJoinsTheCommandsWithDots(): void
    {
        static::assertSame('SW10000.3', VariantCombinations::number(['mainDetail.number', 'n'], 'SW10000', ['Rot', 'XL'], 3));
        static::assertSame('SW10000.Dunkel-Rot.XL', VariantCombinations::number(['mainDetail.number', 'options.name'], 'SW10000', ['Dunkel Rot', 'XL'], 1));
    }

    public function testKeyIgnoresTheOrder(): void
    {
        static::assertSame(VariantCombinations::key([5, 1, 3]), VariantCombinations::key([3, 5, 1]));
        static::assertNotSame(VariantCombinations::key([1, 3]), VariantCombinations::key([1, 3, 5]));
    }

    public function testNumbersOfCopiedVariantsKeepTheSuffix(): void
    {
        static::assertSame('SW20.1', VariantCopier::number('SW10', 'SW20', 'SW10.1', 1));
        static::assertSame('SW20-rot-xl', VariantCopier::number('SW10', 'SW20', 'SW10-rot-xl', 2));
        static::assertSame('SW20.3', VariantCopier::number('SW10', 'SW20', 'ANDERS-7', 3), 'other numbers get {main}.{n}');
        static::assertSame('SW20.4', VariantCopier::number('SW10', 'SW20', 'SW10', 4), 'never the main number itself');
        static::assertSame('SW2.5', VariantCopier::number('SW1', 'SW2', 'SW10.1', 5), 'only followed by a separator');
    }
}
