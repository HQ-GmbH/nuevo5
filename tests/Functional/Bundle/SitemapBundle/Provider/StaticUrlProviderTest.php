<?php

declare(strict_types=1);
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

namespace Shopware\Tests\Functional\Bundle\SitemapBundle\Provider;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SitemapBundle\Provider\StaticUrlProvider;
use Shopware\Bundle\SitemapBundle\Struct\Url;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Routing\Context;
use Shopware\Components\Routing\RouterInterface;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Config;

class StaticUrlProviderTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    #[DataProvider('links')]
    public function testOnlyPagesOfTheShopThatMayBeIndexedAreListed(string $link, bool $listed): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $group = $connection->fetchOne(
            'SELECT shopGroups.`key` FROM s_core_shop_pages shopPages
             INNER JOIN s_cms_static_groups shopGroups ON shopGroups.id = shopPages.group_id
             WHERE shopPages.shop_id = 1 LIMIT 1'
        );
        static::assertIsString($group);
        $connection->insert('s_cms_static', [
            'active' => 1,
            'description' => 'Sitemap test',
            'html' => '',
            '`grouping`' => $group,
            'position' => 0,
            'link' => $link,
            'target' => '',
            'changed' => '2026-12-24 10:00:00',
        ]);
        $id = (int) $connection->lastInsertId();

        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturn("login,\n newsletter,registerFC,support,ticket");
        $router = static::createStub(RouterInterface::class);
        $router->method('generateList')->willReturnCallback(
            static fn (array $list): array => array_map(static fn (array $parameters): string => http_build_query($parameters), $list)
        );
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);

        $urls = (new StaticUrlProvider($router, $connection, $config))->getUrls(new Context(), $context);
        $ids = array_map(static fn (Url $url) => (int) $url->getIdentifier(), $urls);

        static::assertSame($listed, \in_array($id, $ids, true));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function links(): iterable
    {
        yield 'page with its own text' => ['', true];
        yield 'form' => ['shopware.php?sViewport=ticket&sFid=5', true];
        yield 'category' => ['shopware.php?sViewport=cat&sCategory=3', true];
        yield 'category, other notation' => ['shopware.php?controller=cat&sCategory=3', true];
        yield 'page with noindex, other notation' => ['shopware.php?controller=newsletter', false];
        yield 'other website' => ['https://www.example.org/page?x=1', false];
        yield 'JavaScript' => ['javascript:openCookieConsentManager()', false];
        yield 'sitemap itself' => ['shopware.php?sViewport=sitemap', false];
        yield 'page with noindex' => ['shopware.php?sViewport=newsletter', false];
        yield 'unusable parameter' => ['shopware.php?sViewport[]=cat', false];
    }
}
