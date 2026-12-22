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

namespace Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\AdminApi\Dashboard\EmptySearchesTile;
use Nuevo5\AdminApi\Dashboard\DashboardRegistry;
use Nuevo5\AdminApi\Security\AdminApiContext;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Shopware_Components_Acl;

/**
 * Tile "Suche ohne Treffer" of the start page.
 */
class EmptySearchesTileTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    public function testRowsAndLink(): void
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([['searchTerm' => 'becher', 'searchesCount' => '14']]);
        $tile = new EmptySearchesTile($connection);
        $context = new AdminApiContext(null, null, static::createStub(Shopware_Components_Acl::class));

        $content = $tile->load($context, 'de');
        static::assertSame([['label' => '„becher“', 'value' => '14-mal']], $content['rows']);
        static::assertSame('hq-enterprise-search', $content['link']['route']);
        static::assertSame([['label' => '“becher”', 'value' => '14 times']], $tile->load($context, 'en')['rows']);
        static::assertSame('Suche ohne Treffer', $tile->info('de')->label);
    }

    public function testIsAcceptedAsTileOfThePlugin(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::never())->method('error');
        $tile = new EmptySearchesTile(static::createStub(Connection::class));

        static::assertSame([EmptySearchesTile::NAME => $tile], (new DashboardRegistry([$tile], [], $logger))->tiles());
        static::assertSame('HQGmbHEnterpriseSearch', DashboardRegistry::plugin($tile));
    }
}
