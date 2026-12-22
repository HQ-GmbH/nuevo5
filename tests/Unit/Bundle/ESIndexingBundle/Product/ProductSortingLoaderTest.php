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

namespace Shopware\Tests\Unit\Bundle\ESIndexingBundle\Product;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ESIndexingBundle\Product\ProductSortingLoader;

class ProductSortingLoaderTest extends TestCase
{
    public function testManufacturerSortName(): void
    {
        $loader = new ProductSortingLoader(static::createStub(Connection::class));
        $names = ['zeta', 'Über', 'Alpha', 'Straßer', 'adidas', 'Élan', 'Tau'];
        usort($names, static fn (string $a, string $b): int => $loader->getManufacturerSortName($a) <=> $loader->getManufacturerSortName($b));
        static::assertSame(['adidas', 'Alpha', 'Élan', 'Straßer', 'Tau', 'Über', 'zeta'], $names);
        foreach ([null, '', ' '] as $empty) {
            static::assertNull($loader->getManufacturerSortName($empty));
        }
    }
}
