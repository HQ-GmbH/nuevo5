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

use Nuevo5\AdminApi\NumberRange\NumberRangeRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NumberRangeRuleTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: int, 2: int, 3: bool, 4: bool, 5?: bool}>
     */
    public static function changes(): iterable
    {
        yield 'raised' => [NumberRangeRule::ALLOWED, 200, 0, true, false];
        yield 'raised, but still below issued numbers' => [NumberRangeRule::CONFIRM, 200, 3, true, false];
        yield 'unchanged' => [NumberRangeRule::ALLOWED, 100, 3, true, false];
        yield 'lowered without issued numbers above' => [NumberRangeRule::ALLOWED, 50, 0, true, false];
        yield 'invoices above' => [NumberRangeRule::REFUSED, 50, 1, true, false];
        yield 'orders above' => [NumberRangeRule::CONFIRM, 50, 1, false, false];
        yield 'lowered without knowing all numbers' => [NumberRangeRule::CONFIRM, 50, 0, false, false, false];
        yield 'invoices with letters, lowered' => [NumberRangeRule::CONFIRM, 50, 0, true, false, false];
        yield 'raised without knowing all numbers' => [NumberRangeRule::ALLOWED, 200, 0, true, false, false];
        yield 'articles above are left out by the shop' => [NumberRangeRule::ALLOWED, 50, 1, false, true];
    }

    #[DataProvider('changes')]
    public function testDecision(string $expected, int $new, int $issuedAbove, bool $accounting, bool $skipsTaken, bool $complete = true): void
    {
        static::assertSame($expected, NumberRangeRule::decide(100, $new, $issuedAbove, $accounting, $skipsTaken, $complete));
    }
}
