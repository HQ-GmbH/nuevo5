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

namespace Shopware\Tests\Unit\Components\Dbal;

use Nuevo5\Components\Dbal\RequestedSorting;
use PHPUnit\Framework\TestCase;

class RequestedSortingTest extends TestCase
{
    private const COLUMNS = ['name' => 'p.name', 'installed' => 'p.installation_date IS NULL'];

    public function testUsesOnlyKnownNames(): void
    {
        $sort = [
            ['property' => 'installed', 'direction' => 'DESC'],
            ['property' => 'p.name', 'direction' => 'ASC'],
            ['property' => 'name, 1', 'direction' => 'ASC'],
            ['property' => ['name']],
            ['direction' => 'ASC'],
            'name',
            null,
            ['property' => 'name', 'direction' => 'desc'],
            ['property' => 'name'],
        ];

        static::assertSame([
            ['column' => 'p.installation_date IS NULL', 'direction' => 'DESC'],
            ['column' => 'p.name', 'direction' => 'DESC'],
            ['column' => 'p.name', 'direction' => 'ASC'],
        ], RequestedSorting::of($sort, self::COLUMNS));
    }

    public function testASortingThatIsNoList(): void
    {
        foreach ([null, '', 'name', 1, []] as $sort) {
            static::assertSame([], RequestedSorting::of($sort, self::COLUMNS));
        }
    }

    public function testDirectionIsOneOfTwo(): void
    {
        foreach (['ASC' => 'ASC', ' asc ' => 'ASC', 'DESC' => 'DESC', 'desc' => 'DESC', 'DESC, 1' => 'ASC', '' => 'ASC'] as $direction => $expected) {
            static::assertSame($expected, RequestedSorting::direction($direction), $direction);
        }
        static::assertSame('ASC', RequestedSorting::direction(['DESC']));
        static::assertSame('DESC', RequestedSorting::direction(null, 'DESC'));
        static::assertSame('DESC', RequestedSorting::direction('other', 'DESC'));
        static::assertSame('ASC', RequestedSorting::direction('ASC', 'DESC'));
    }
}
