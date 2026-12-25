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

namespace Shopware\Tests\Unit\Components\Model;

use Nuevo5\Components\Model\FieldNames;
use PHPUnit\Framework\TestCase;
use Shopware\Models\ProductFeed\ProductFeed;
use Shopware\Models\Site\Site;

class FieldNamesTest extends TestCase
{
    public function testFieldsGetTheSpellingOfTheirSetter(): void
    {
        static::assertSame(
            ['ownFilter' => 'a', 'fileName' => 'b', 'unknownField' => 'c', 5 => 'd', '' => 'e'],
            FieldNames::canonical(ProductFeed::class, ['OwnFilter' => 'a', 'filename' => 'b', 'unknownField' => 'c', 5 => 'd', '' => 'e'])
        );
        static::assertSame(['hash' => 1], FieldNames::canonical(new ProductFeed(), ['HASH' => 1]));
    }

    public function testRegularSpellingApplies(): void
    {
        static::assertSame(['hash' => 'regular'], FieldNames::canonical(ProductFeed::class, ['Hash' => 'first', 'hash' => 'regular', 'HASH' => 'last']));
        static::assertSame(['hash' => 'last'], FieldNames::canonical(ProductFeed::class, ['Hash' => 'first', 'HASH' => 'last']));
    }

    public function testNamesOfPropertiesStay(): void
    {
        static::assertSame(['tpl1variable' => 'a'], FieldNames::canonical(Site::class, ['tpl1variable' => 'a']));
        static::assertSame(['tpl1variable' => 'a'], FieldNames::canonical(Site::class, ['TPL1Variable' => 'a']));
    }
}
