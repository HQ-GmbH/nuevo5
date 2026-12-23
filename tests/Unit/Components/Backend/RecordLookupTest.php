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

namespace Shopware\Tests\Unit\Components\Backend;

use Nuevo5\Components\Backend\RecordLookup;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class RecordLookupTest extends TestCase
{
    #[TestWith([5, 5])]
    #[TestWith(['5', 5])]
    #[TestWith(['05', 5])]
    #[TestWith([0, null])]
    #[TestWith(['0', null])]
    #[TestWith([-1, null])]
    #[TestWith(['-1', null])]
    #[TestWith(['', null])]
    #[TestWith([null, null])]
    #[TestWith([true, null])]
    #[TestWith([1.5, null])]
    #[TestWith(['5abc', null])]
    #[TestWith([' 5', null])]
    #[TestWith([[5], null])]
    #[TestWith(['99999999999999999999', null])]
    public function testOnlyPositiveWholeNumbersAreIds(mixed $value, ?int $id): void
    {
        static::assertSame($id, RecordLookup::id($value));
    }

    #[TestWith([null, true])]
    #[TestWith(['', true])]
    #[TestWith([0, true])]
    #[TestWith(['0', true])]
    #[TestWith([1, false])]
    #[TestWith([-1, false])]
    #[TestWith(['abc', false])]
    #[TestWith([[], false])]
    public function testNewRecordsHaveNoId(mixed $value, bool $isNew): void
    {
        static::assertSame($isNew, RecordLookup::isNew($value));
    }
}
