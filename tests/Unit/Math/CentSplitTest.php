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

use Nuevo5\Math\CentSplit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CentSplitTest extends TestCase
{
    /**
     * @return iterable<string, array{float, list<float>, list<float>}>
     */
    public static function amounts(): iterable
    {
        yield 'even' => [5.0, [1.0, 1.0], [2.5, 2.5]];
        yield 'half a cent left over' => [5.01, [1.0, 1.0], [2.51, 2.5]];
        yield 'discount as a surcharge of the same size' => [-5.01, [1.0, 1.0], [-2.51, -2.5]];
        yield 'three thirds' => [10.0, [1.0, 1.0, 1.0], [3.34, 3.33, 3.33]];
        yield 'the largest loss gets the cent' => [0.05, [1.0, 2.0], [0.02, 0.03]];
        yield 'one cent' => [0.01, [1.0, 3.0], [0.0, 0.01]];
        yield 'nothing' => [0.0, [1.0, 2.0], [0.0, 0.0]];
        yield 'without weights everything in the first part' => [4.9, [0.0, 0.0], [4.9, 0.0]];
        yield 'no parts' => [4.9, [], []];
    }

    /**
     * @param list<float> $weights
     * @param list<float> $expected
     */
    #[DataProvider('amounts')]
    public function testDivides(float $amount, array $weights, array $expected): void
    {
        static::assertEquals($expected, CentSplit::divide($amount, $weights));
    }

    public function testPartsAlwaysAddUp(): void
    {
        for ($cents = 1; $cents <= 2000; $cents += 7) {
            $parts = CentSplit::divide($cents / 100, [12.3, 45.67, 0.01]);
            static::assertSame($cents, (int) round(array_sum($parts) * 100));
        }
    }
}
