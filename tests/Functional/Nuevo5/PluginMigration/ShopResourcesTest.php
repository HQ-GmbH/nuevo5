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

namespace Shopware\Tests\Functional\Nuevo5\PluginMigration;

use Doctrine\DBAL\Connection;
use Nuevo5\PluginMigration\Scanner\BackendControllers;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * The scanner runs without a database and has its own list of the resources of the shop.
 */
class ShopResourcesTest extends TestCase
{
    use ContainerTrait;

    public function testListContainsTheResourcesOfTheInstallation(): void
    {
        $names = $this->getContainer()->get(Connection::class)->fetchFirstColumn('SELECT name FROM s_core_acl_resources WHERE pluginID IS NULL');

        static::assertContains('order', $names);
        static::assertSame([], array_values(array_diff($names, BackendControllers::SHOP_RESOURCES)));
    }
}
