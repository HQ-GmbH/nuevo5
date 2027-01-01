<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\Depends;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\ProductFeed\ProductFeed;
use Shopware\Models\ProductFeed\Repository;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class ProductFeedTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;

    private Repository $repository;

    /**
     * @var array<string, string|null>
     */
    private array $feedData = [
        'name' => 'UnitTest Produktsuche',
        'lastExport' => '2012-06-13 13:45:12',
        'active' => '1',
        'hash' => '0805bbb935327228edb5374083b81416',
        'show' => '1',
        'countArticles' => '89',
        'expiry' => '2000-01-01 00:00:00',
        'interval' => '3456',
        'formatId' => '2',
        'lastChange' => '0000-00-00 00:00:00',
        'fileName' => 'export.txt',
        'encodingId' => '2',
        'categoryId' => null,
        'currencyId' => '1',
        'customerGroupId' => '1',
        'partnerId' => '',
        'languageId' => null,
        'activeFilter' => '0',
        'imageFilter' => '0',
        'stockminFilter' => '0',
        'instockFilter' => '0',
        'priceFilter' => '0',
        'ownFilter' => '',
        'header' => '{#BOM#}{strip}id{#S#}{/strip}{#L#}',
        'body' => '',
        'footer' => '',
        'countFilter' => '0',
        'shopId' => '1',
        'variantExport' => '1',
    ];

    private ModelManager $manager;

    /**
     * Standard set up for every test - just disable auth
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->manager = $this->getContainer()->get('models');
        $this->repository = $this->manager->getRepository(ProductFeed::class);

        // Disable auth and acl
        $this->getContainer()->get('plugins')->Backend()->Auth()->setNoAuth();
        $this->getContainer()->get('plugins')->Backend()->Auth()->setNoAcl();
    }

    /**
     * test the feed list
     */
    public function testGetFeeds(): void
    {
        // Delete old data
        $feeds = $this->repository->findBy(['hash' => '0805bbb935327228edb5374083b81416']);
        foreach ($feeds as $testFeed) {
            $this->manager->remove($testFeed);
        }
        $this->manager->flush();

        $feed = $this->createDummy();
        $this->dispatch('backend/ProductFeed/getFeeds?page=1&start=0&limit=30');
        static::assertTrue($this->View()->getAssign('success'));
        $returnData = $this->View()->getAssign('data');
        static::assertNotEmpty($returnData);
        static::assertGreaterThan(0, $this->View()->getAssign('totalCount'));
        $foundDummyFeed = [];
        foreach ($returnData as $feedData) {
            if ($feedData['name'] === $feed->getName()) {
                $foundDummyFeed = $feedData;
            }
        }

        static::assertEquals($feed->getId(), $foundDummyFeed['id']);
        $this->manager->remove($feed);
        $this->manager->flush();
    }

    /**
     * test adding a feed
     *
     * @return int The id to for the testUpdateFeed Method
     */
    public function testAddFeed(): int
    {
        $params = $this->feedData;
        $this->Request()->setParams($params);

        $this->dispatch('backend/ProductFeed/saveFeed');
        static::assertTrue($this->View()->getAssign('success'));
        static::assertNotEmpty($this->View()->getAssign('data'));
        static::assertEquals($params['name'], $this->View()->getAssign('data')['name']);

        return $this->View()->getAssign('data')['id'];
    }

    /**
     * test the getDetailFeed Method
     *
     * @return int The id to for the testUpdateFeed Method
     */
    #[Depends('testAddFeed')]
    public function testGetDetailFeed(int $id): int
    {
        $params['feedId'] = $id;
        $this->Request()->setParams($params);
        $this->dispatch('backend/ProductFeed/getDetailFeed');
        static::assertTrue($this->View()->getAssign('success'));
        $returningData = $this->View()->getAssign('data');
        $dummyFeedData = $this->feedData;
        static::assertEquals($dummyFeedData['name'], $returningData['name']);
        static::assertEquals($dummyFeedData['active'], $returningData['active']);
        static::assertEquals($dummyFeedData['hash'], $returningData['hash']);
        static::assertEquals($dummyFeedData['countArticles'], $returningData['countArticles']);
        static::assertEquals($dummyFeedData['formatId'], $returningData['formatId']);
        static::assertEquals($dummyFeedData['fileName'], $returningData['fileName']);
        static::assertEquals($dummyFeedData['customerGroupId'], $returningData['customerGroupId']);
        static::assertEquals($dummyFeedData['header'], $returningData['header']);
        static::assertEquals($dummyFeedData['body'], $returningData['body']);
        static::assertEquals($dummyFeedData['footer'], $returningData['footer']);
        static::assertEquals($dummyFeedData['shopId'], $returningData['shopId']);

        return $id;
    }

    /**
     * test updating a feed
     */
    #[Depends('testGetDetailFeed')]
    public function testUpdateFeed(int $id): int
    {
        $params = $this->feedData;
        $params['feedId'] = $id;
        $params['name'] = 'phpUnit Test New Name';
        $this->Request()->setParams($params);

        $this->dispatch('backend/ProductFeed/saveFeed');

        static::assertTrue($this->View()->getAssign('success'));
        static::assertNotEmpty($this->View()->getAssign('data'));
        static::assertEquals($params['name'], $this->View()->getAssign('data')['name']);

        return $id;
    }

    /**
     * nuevo5: the same check as in the new backend. An old filter does not block the other fields.
     */
    public function testOwnFilterIsTriedBeforeItIsSaved(): void
    {
        $save = function (array $params): array {
            $this->resetRequest()->resetResponse();
            $this->Request()->setParams(array_merge($this->feedData, $params));
            $this->dispatch('backend/ProductFeed/saveFeed');

            return $this->View()->getAssign();
        };
        $count = (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_export');
        $answer = $save(['ownFilter' => 'n5_no_such_column = 1']);
        static::assertFalse($answer['success']);
        static::assertNotEmpty($answer['message']);
        static::assertFalse($save(['ownFilter' => 'a.id IN (SELECT id FROM s_core_auth)'])['success']);
        static::assertSame($count, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_export'));

        // Text in the fields for numbers counts as the number the table stores
        $answer = $save(['ownFilter' => 'a.id > 1', 'active' => '0', 'instockFilter' => '3 pieces (or more', 'priceFilter' => '9.5 euro', 'categoryId' => '3 shoes', 'countFilter' => 'all']);
        static::assertTrue($answer['success'], (string) ($answer['message'] ?? ''));
        $id = (int) $answer['data']['id'];
        static::assertEquals([3, 9.5, 3, 0], $this->connection()->fetchNumeric('SELECT instock_filter, price_filter, categoryID, count_filter FROM s_export WHERE id = ?', [$id]));
        try {
            static::assertFalse($save(['id' => $id, 'ownFilter' => 'n5_no_such_column = 1', 'active' => '0'])['success']);
            static::assertSame('a.id > 1', $this->connection()->fetchOne('SELECT own_filter FROM s_export WHERE id = ?', [$id]));

            $this->connection()->update('s_export', ['own_filter' => 'n5_no_such_column = 1'], ['id' => $id]);
            $this->manager->clear();
            $old = ['id' => $id, 'ownFilter' => 'n5_no_such_column = 1', 'name' => 'n5 renamed'];
            static::assertTrue($save(['active' => '0'] + $old)['success'], 'unchanged and not in use');
            static::assertFalse($save(['active' => '1'] + $old)['success'], 'in use from now on');
            static::assertSame(0, (int) $this->connection()->fetchOne('SELECT active FROM s_export WHERE id = ?', [$id]));
        } finally {
            $this->connection()->delete('s_export', ['id' => $id]);
        }
    }

    /**
     * test delete the feed method
     */
    #[Depends('testUpdateFeed')]
    public function testDeleteFeed(int $id): void
    {
        $params = [];
        $params['id'] = $id;
        $this->Request()->setParams($params);
        $this->dispatch('backend/ProductFeed/deleteFeed');
        static::assertTrue($this->View()->getAssign('success'));
        static::assertNull($this->repository->find($params['id']));
    }

    /**
     * test getSuppliers action
     */
    public function testGetSuppliersAction(): void
    {
        $this->dispatch('backend/ProductFeed/getSuppliers');
        static::assertTrue($this->View()->getAssign('success'));
        static::assertGreaterThan(0, $this->View()->getAssign('total'));
    }

    /**
     * test getArticles action
     */
    public function testGetArticlesAction(): void
    {
        $this->dispatch('backend/ProductFeed/getArticles');
        static::assertTrue($this->View()->getAssign('success'));
        static::assertCount(20, $this->View()->getAssign('data'));
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }

    /**
     * Creates the dummy feed
     */
    private function getDummyFeed(): ProductFeed
    {
        $feed = new ProductFeed();
        $feedData = $this->feedData;
        $feed->fromArray($feedData);

        return $feed;
    }

    /**
     * helper method to create the dummy object
     */
    private function createDummy(): ProductFeed
    {
        $feed = $this->getDummyFeed();
        $this->manager->persist($feed);
        $this->manager->flush();

        return $feed;
    }
}
