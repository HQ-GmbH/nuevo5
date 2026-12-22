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

namespace Shopware\Tests\Functional\Plugins\HQGmbHEnterpriseSearch;

use Doctrine\DBAL\Connection;
use Elasticsearch\Client;
use HQGmbHEnterpriseSearch\Bundle\SearchBundleES\BlogSearch;
use HQGmbHEnterpriseSearch\Components\SettingProviderInterface;
use HQGmbHEnterpriseSearch\Models\Settings;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ESIndexingBundle\IndexFactoryInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\ShopIndex;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductSearchInterface;
use Shopware\Bundle\SearchBundle\ProductSearchResult;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Attribute;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch\PluginAutoloader;

/**
 * The search shows blog articles under the same conditions as the blog itself.
 */
class BlogSearchTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testHiddenArticlesAreReplacedByTheNextHits(): void
    {
        PluginAutoloader::register();
        $connection = $this->getContainer()->get(Connection::class);
        $ids = array_map(intval(...), $connection->fetchFirstColumn('SELECT id FROM s_blog WHERE category_id = 17 ORDER BY id LIMIT 3'));
        static::assertCount(3, $ids);
        $connection->executeStatement('UPDATE s_blog SET active = 1, shop_ids = NULL, display_date = "2020-01-01 00:00:00" WHERE category_id = 17');

        static::assertSame([$ids[0], $ids[1]], $this->find($ids));

        $connection->update('s_blog', ['display_date' => '2098-01-01 00:00:00'], ['id' => $ids[0]]);
        static::assertSame([$ids[1], $ids[2]], $this->find($ids));

        $connection->insert('s_categories_avoid_customergroups', ['categoryID' => 17, 'customergroupID' => 1]);
        static::assertSame([], $this->find($ids));
        static::assertSame([], $this->find([]));
    }

    /**
     * @param list<int> $hits
     *
     * @return list<int> with a limit of two articles
     */
    private function find(array $hits): array
    {
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);
        $criteria = new Criteria();
        $criteria->addCondition(new SearchTermCondition('test'));

        $client = static::createStub(Client::class);
        $client->method('search')->willReturn(['hits' => ['hits' => array_map(
            static fn (int $id): array => ['_source' => ['id' => $id, 'title' => 'n5', 'category' => 'n5', 'categoryid' => 17]],
            $hits
        )]]);
        $products = static::createStub(ProductSearchInterface::class);
        $products->method('search')->willReturn(new ProductSearchResult([], 0, [], $criteria, $context));
        $indexes = static::createStub(IndexFactoryInterface::class);
        $indexes->method('createShopIndex')->willReturn(new ShopIndex('n5', $context->getShop(), 'blog'));
        $settings = new Settings();
        $settings->setBlogMaxItems(2);
        $provider = static::createStub(SettingProviderInterface::class);
        $provider->method('getSetting')->willReturn($settings);

        $result = (new BlogSearch($client, $products, $indexes, $provider, $this->getContainer()))->search($criteria, $context);

        $attribute = $result->getAttribute('swag_elastic_search');
        static::assertInstanceOf(Attribute::class, $attribute);

        return array_values(array_map(static fn ($blog): int => (int) $blog->getId(), $attribute->get('blog')));
    }
}
