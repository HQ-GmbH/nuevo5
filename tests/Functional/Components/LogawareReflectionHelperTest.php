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

namespace Shopware\Tests\Functional\Components;

use ArrayObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\SearchBundle\Sorting\ProductNameSorting;
use Shopware\Components\LogawareReflectionHelper;

class LogawareReflectionHelperTest extends TestCase
{
    public function testOnlySearchClassesAreCreated(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('critical')->with(static::stringContains(ArrayObject::class));

        $result = (new LogawareReflectionHelper($logger))->unserialize([
            ProductNameSorting::class . '|1' => ['direction' => 'DESC'],
            ArrayObject::class => [],
        ], 'test');

        static::assertCount(1, $result);
        static::assertInstanceOf(ProductNameSorting::class, $result[0]);
    }
}
