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

namespace Shopware\Tests\Functional\Regressions;

use Doctrine\DBAL\Connection;
use Enlight_Controller_Request_RequestTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\AttributeBundle\Repository\SearchCriteria;
use Shopware\Bundle\AttributeBundle\Repository\Searcher\SearcherInterface;
use Shopware\Components\Api\Resource\Resource;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Detail;
use Shopware\Models\Blog\Blog;
use Shopware\Models\Blog\Repository as BlogRepository;
use Shopware\Models\CustomerStream\CustomerStream;
use Shopware\Models\CustomerStream\CustomerStreamRepositoryInterface;
use Shopware\Models\Order\Order;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\TestReflectionHelper;
use Shopware_Components_Acl;

/**
 * Lists with equal values and queries for one of several rows do not depend on the order in which the database reads.
 */
class StableOrderTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const MAIL = 'stable-order@example.com';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    protected function tearDown(): void
    {
        $session = $this->getContainer()->get('session');
        foreach (['sUserId', 'sUserMail', 'sUserPasswordChangeDate', 'sUserGroup', 'sUserGroupData', 'sessionId'] as $key) {
            $session->offsetUnset($key);
        }
        $this->getContainer()->get('front')->setRequest(new Enlight_Controller_Request_RequestTestCase());

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3: string, 4?: string}> resource, property, table, column, ids
     */
    public static function restLists(): iterable
    {
        yield 'orders' => ['order', 'status', 's_order', 'status', 'SELECT id FROM s_order'];
        yield 'articles' => ['article', 'pseudoSales', 's_articles', 'pseudosales'];
        yield 'variants' => ['variant', 'active', 's_articles_details', 'active', 'SELECT DISTINCT d.id FROM s_articles_details d JOIN s_articles_prices p ON p.articledetailsID = d.id JOIN s_core_customergroups g ON g.groupkey = p.pricegroup JOIN s_articles a ON a.id = d.articleID'];
        yield 'customers' => ['customer', 'active', 's_user', 'active'];
        yield 'countries' => ['country', 'countries.position', 's_core_countries', 'position'];
        yield 'customer groups' => ['customer_group', 'customerGroup.mode', 's_core_customergroups', 'mode'];
        yield 'customer streams' => ['customer_stream', 'stream.name', 's_customer_streams', 'name'];
        yield 'shops' => ['shop', 'position', 's_core_shops', 'position'];
        yield 'translations' => ['translation', 'translation.type', 's_core_translations', 'objecttype'];
        yield 'users' => ['user', 'active', 's_core_auth', 'active'];
    }

    #[DataProvider('restLists')]
    public function testPagesOfRestListsWithEqualValues(string $resource, string $property, string $table, string $column, ?string $ids = null): void
    {
        if ($resource === 'customer_stream') {
            foreach (['A', 'B', 'C'] as $name) {
                $this->connection->insert('s_customer_streams', ['name' => $name, 'conditions' => '{}', 'description' => '']);
            }
        }
        if ($resource === 'user') {
            foreach (['stable-a', 'stable-b', 'stable-c'] as $name) {
                $this->connection->executeStatement(
                    'INSERT INTO s_core_auth (roleID, username, password, apiKey, localeID, sessionID, lastlogin, name, email, active) SELECT roleID, ?, password, NULL, localeID, ?, lastlogin, ?, ?, 1 FROM s_core_auth ORDER BY id LIMIT 1',
                    [$name, $name, $name, $name . '@example.com']
                );
            }
        }
        if ($resource === 'translation') {
            // Translations of one type exist several times, the type itself is part of a unique index
            $expected = $this->connection->fetchFirstColumn("SELECT CONCAT(objecttype, '/', objectkey, '/', objectlanguage) FROM s_core_translations ORDER BY objecttype DESC, id DESC LIMIT 4");
        } else {
            $this->connection->executeStatement(sprintf('UPDATE %s SET %s = 1', $table, $column));
            $expected = $this->connection->fetchFirstColumn(($ids ?? 'SELECT id FROM ' . $table) . ' ORDER BY id DESC LIMIT 4');
        }
        $expected = array_map('strval', $expected);
        static::assertGreaterThan(1, \count($expected));

        $api = $this->getContainer()->get('shopware.api.' . $resource);
        static::assertInstanceOf(Resource::class, $api);
        static::assertTrue(method_exists($api, 'getList'));
        if ($resource === 'user') {
            $acl = static::createStub(Shopware_Components_Acl::class);
            $acl->method('has')->willReturn(true);
            $acl->method('isAllowed')->willReturn(true);
            $api->setAcl($acl);
            $api->setRole('stable');
        }
        $orderBy = [['property' => $property, 'direction' => 'DESC']];
        $found = [];
        foreach (array_keys($expected) as $offset) {
            $data = array_values($api->getList($offset, 1, [], $orderBy)['data']);
            static::assertCount(1, $data);
            // The list of the translations has no ids
            $found[] = (string) ($data[0]['id'] ?? $data[0]['type'] . '/' . $data[0]['key'] . '/' . $data[0]['shopId']);
        }

        static::assertSame($expected, $found);
    }

    public function testTieBreakerComesLastAndOnlyOnce(): void
    {
        $repository = $this->getContainer()->get(ModelManager::class)->getRepository(Order::class);
        $order = static fn (array $orderBy): string => (string) strstr($repository->createQueryBuilder('orders')->addOrderBy($orderBy)->addTieBreaker('orders.id')->getDQL(), 'ORDER BY');

        static::assertSame('ORDER BY orders.id ASC', $order([]));
        static::assertSame('ORDER BY orders.status ASC, orders.id ASC', $order([['property' => 'status']]));
        static::assertSame('ORDER BY orders.status ASC, orders.cleared DESC, orders.id DESC', $order([['property' => 'status'], ['property' => 'cleared', 'direction' => 'DESC']]));
        static::assertStringEndsWith('ORDER BY _score DESC, orders.id ASC', $repository->createQueryBuilder('orders')->addSelect('orders.status AS _score')->orderBy('_score', 'DESC')->addTieBreaker('orders.id')->getDQL());
        static::assertSame('ORDER BY orders.id DESC, orders.status ASC', $order([['property' => 'id', 'direction' => 'DESC'], ['property' => 'status']]));

        $variants = $this->getContainer()->get(ModelManager::class)->getRepository(Detail::class)->createQueryBuilder('detail');
        static::assertStringEndsWith('ORDER BY detail.number DESC', $variants->orderBy('detail.number', 'DESC')->addTieBreaker('detail.id')->getDQL(), 'The number is unique');
        static::assertStringEndsWith('ORDER BY detail.supplierNumber DESC, detail.id DESC', $variants->orderBy('detail.supplierNumber', 'DESC')->addTieBreaker('detail.id')->getDQL());
    }

    public function testSelectionFieldsWithEqualNames(): void
    {
        $article = $this->connection->fetchOne('SELECT articleID FROM s_articles_details GROUP BY articleID HAVING COUNT(*) > 4 ORDER BY articleID LIMIT 1');
        $numbers = $this->connection->fetchFirstColumn('SELECT ordernumber FROM s_articles_details WHERE articleID = ? ORDER BY id DESC', [$article]);
        $criteria = new SearchCriteria(Detail::class);
        $criteria->conditions = [['property' => 'article.id', 'value' => (int) $article]];
        $criteria->sortings = [['property' => 'article.name', 'direction' => 'DESC']];

        static::assertSame($numbers, $this->searchPages('shopware_attribute.product_searcher', $criteria, \count($numbers)));

        $ids = [];
        for ($i = 0; $i < 4; ++$i) {
            $this->connection->insert('s_customer_streams', ['name' => self::MAIL, 'conditions' => '{}', 'description' => '']);
            array_unshift($ids, (int) $this->connection->lastInsertId());
        }
        $criteria = new SearchCriteria(CustomerStream::class);
        $criteria->conditions = [['property' => 'name', 'value' => self::MAIL]];
        $criteria->sortings = [['property' => 'name', 'direction' => 'DESC']];

        static::assertSame($ids, array_map('intval', $this->searchPages('shopware_attribute.customer_stream_searcher', $criteria, 4)));
    }

    public function testMultiEditListWithEqualNames(): void
    {
        $article = $this->connection->fetchOne('SELECT articleID FROM s_articles_details GROUP BY articleID HAVING COUNT(*) > 4 ORDER BY articleID LIMIT 1');
        $expected = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT d.id FROM s_articles_details d JOIN s_articles_attributes a ON a.articledetailsID = d.id WHERE d.articleID = ? ORDER BY d.id DESC',
            [$article]
        ));
        $filter = $this->getContainer()->get('multi_edit.product.filter');
        $tokens = [
            ['type' => 'attribute', 'token' => 'ARTICLE.ID'],
            ['type' => 'binaryOperators', 'token' => '='],
            ['type' => 'values', 'token' => (string) $article],
        ];

        $found = [];
        foreach (array_keys($expected) as $offset) {
            $query = $filter->getFilterQuery($tokens, $offset, 1, ['property' => 'Article_name', 'direction' => 'DESC']);
            [$ids] = $filter->getPaginatedResult($query);
            $found[] = $ids[0] ?? null;
        }

        static::assertSame($expected, $found);
    }

    public function testLoginAndNewPasswordUseTheAccountOfTheShop(): void
    {
        $admin = $this->getContainer()->get('modules')->Admin();
        $other = $this->createAccount((int) $admin->subshopId + 1000, 'other');
        $own = $this->createAccount((int) $admin->subshopId, 'own');
        $this->createAccount((int) $admin->subshopId, 'later');
        $this->connection->insert('s_user_addresses', ['user_id' => $own, 'salutation' => 'mr', 'firstname' => 'Max', 'lastname' => 'Own', 'zipcode' => '12345', 'city' => 'City', 'country_id' => 2]);
        $address = (int) $this->connection->lastInsertId();
        $this->connection->update('s_user', ['default_billing_address_id' => $address, 'default_shipping_address_id' => $address], ['id' => $own]);
        $scoped = $admin->scopedRegistration;
        $admin->scopedRegistration = false;

        try {
            static::assertSame($own, $admin->sGetUserByMail(self::MAIL));
            $this->connection->update('s_user', ['active' => 0], ['email' => self::MAIL, 'subshopID' => $admin->subshopId]);
            static::assertSame($other, $admin->sGetUserByMail(self::MAIL), 'The login takes the only active account, so the new password has to be for it');
            $this->connection->update('s_user', ['active' => 1], ['email' => self::MAIL]);

            foreach ([false, true] as $ignoreAccountMode) {
                $request = new Enlight_Controller_Request_RequestTestCase();
                $request->setPost(['email' => self::MAIL, 'password' => 'own']);
                $this->getContainer()->get('front')->setRequest($request);
                $this->getContainer()->get('session')->offsetUnset('sUserId');

                $result = $admin->sLogin($ignoreAccountMode);
                static::assertIsArray($result);
                static::assertEmpty($result['sErrorMessages']);
                static::assertSame($own, (int) $this->getContainer()->get('session')->offsetGet('sUserId'));
            }
        } finally {
            $admin->scopedRegistration = $scoped;
        }
    }

    public function testNewsletterGroupAndNameBelongTogether(): void
    {
        foreach ([1 => 'Max', 2 => 'Erika'] as $group => $name) {
            $this->connection->insert('s_campaigns_groups', ['name' => $name . ' group']);
            $groups[$group] = (int) $this->connection->lastInsertId();
            $this->connection->insert('s_campaigns_maildata', ['email' => self::MAIL, 'groupID' => $groups[$group], 'firstname' => $name, 'added' => '2026-01-01 00:00:00']);
        }
        foreach ([2, 1] as $group) {
            $this->connection->insert('s_campaigns_mailaddresses', ['customer' => 0, 'groupID' => $groups[$group], 'email' => self::MAIL, 'lastmailing' => 0, 'lastread' => 0]);
        }

        $recipient = $this->getContainer()->get('shopware_controllers_backend_newsletter')->getMailingUserByEmail(self::MAIL);

        static::assertSame('Erika group', $recipient['group']);
        static::assertSame('Erika', $recipient['firstname']);
    }

    public function testStepsOfTheVariantGenerator(): void
    {
        $groups = [];
        // The group with the lower position is the second one, the names are in reverse order of the ids
        foreach ([2, 1] as $position) {
            $this->connection->insert('s_article_configurator_groups', ['name' => 'Stable ' . $position, 'position' => $position]);
            $group = ['id' => (int) $this->connection->lastInsertId(), 'active' => true, 'position' => $position, 'options' => []];
            foreach (['H', 'G', 'F', 'E', 'D', 'C', 'B', 'A'] as $name) {
                $this->connection->insert('s_article_configurator_options', ['group_id' => $group['id'], 'name' => $name, 'position' => 0]);
                $group['options'][] = ['id' => (int) $this->connection->lastInsertId(), 'active' => true];
            }
            $groups[] = $group;
        }
        $expected = [];
        foreach ($groups[1]['options'] as $outer) {
            foreach ($groups[0]['options'] as $inner) {
                $expected[] = $outer['id'] . '-' . $inner['id'];
            }
        }

        $controller = $this->getContainer()->get('shopware_controllers_backend_article');
        $method = TestReflectionHelper::getMethod($controller::class, 'prepareGeneratorData');
        $found = [];
        for ($offset = 0; $offset < 64; $offset += 10) {
            foreach ($this->connection->fetchAllAssociative($method->invoke($controller, $groups, $offset, 10)['sql']) as $row) {
                $found[] = $row['o' . $groups[1]['id'] . 'Id'] . '-' . $row['o' . $groups[0]['id'] . 'Id'];
            }
        }

        static::assertSame($expected, $found);
    }

    public function testBlogArticlesOfTheSameDate(): void
    {
        $ids = $this->createBlogArticles(['2025-01-01', '2025-01-01', '2025-01-01', '2025-01-01']);
        $manager = $this->getContainer()->get(ModelManager::class);
        $repository = $manager->getRepository(Blog::class);
        static::assertInstanceOf(BlogRepository::class, $repository);

        $found = [];
        foreach (array_keys($ids) as $offset) {
            $page = iterator_to_array($manager->createPaginator($repository->getListQuery([17], $offset, 1, [['property' => 'blog.title', 'value' => self::MAIL]])));
            $found[] = $page[0]->getId();
        }

        static::assertSame(array_reverse($ids), $found);
    }

    public function testStepsOfTheCustomerSearchIndex(): void
    {
        for ($day = 9; $day > 0; --$day) {
            $this->createAccount(1, 'secret', '2000-01-0' . $day);
        }
        $repository = $this->getContainer()->get(CustomerStreamRepositoryInterface::class);
        $expected = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_user ORDER BY id LIMIT 250'));

        static::assertSame($expected, array_map('intval', $repository->fetchSearchIndexIds(0, true)));
    }

    /**
     * The steps count landing pages, not the rows with their categories.
     */
    public function testStepsOfTheLandingPageAddresses(): void
    {
        $rewriteTable = $this->getContainer()->get('modules')->RewriteTable();
        $rewriteTable->baseSetup();
        $this->connection->executeStatement('UPDATE s_emotion SET is_landingpage = 0');
        $pages = [];
        for ($i = 0; $i < 4; ++$i) {
            $this->connection->insert('s_emotion', [
                'active' => 1, 'name' => 'Stable order ' . $i, 'cell_spacing' => 0, 'cell_height' => 0, 'article_height' => 0, '`rows`' => 0, 'show_listing' => 0,
                'is_landingpage' => 1, 'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '',
            ]);
            $pages[] = 'sViewport=campaign&emotionId=' . $this->connection->lastInsertId();
            $id = (int) $this->connection->lastInsertId();
            $this->connection->insert('s_emotion_shops', ['emotion_id' => $id, 'shop_id' => 1]);
            $this->connection->executeStatement('INSERT INTO s_emotion_categories (emotion_id, category_id) SELECT ?, id FROM s_categories ORDER BY id LIMIT 3', [$id]);
        }

        $rewriteTable->sCreateRewriteTableCampaigns(0, 2);
        $rewriteTable->sCreateRewriteTableCampaigns(2, 2);

        static::assertSame($pages, $this->connection->fetchFirstColumn(
            "SELECT org_path FROM s_core_rewrite_urls WHERE subshopID = 1 AND main = 1 AND path LIKE '%stable-order-%' ORDER BY path"
        ));
    }

    /**
     * @return list<string>
     */
    private function searchPages(string $service, SearchCriteria $criteria, int $total): array
    {
        $searcher = $this->getContainer()->get($service);
        static::assertInstanceOf(SearcherInterface::class, $searcher);
        $criteria->limit = 1;
        $found = [];
        for ($criteria->offset = 0; $criteria->offset < $total; ++$criteria->offset) {
            $result = $searcher->search($criteria);
            static::assertSame($total, $result->getCount());
            $found[] = (string) $result->getIdentifiers()[0];
        }

        return $found;
    }

    private function createAccount(int $shopId, string $password, string $firstLogin = '2026-01-01'): int
    {
        $this->connection->insert('s_user', [
            'email' => self::MAIL, 'password' => md5($password), 'encoder' => 'md5', 'active' => 1, 'accountmode' => 0, 'confirmationkey' => '', 'customergroup' => 'EK',
            'paymentpreset' => 0, 'language' => '1', 'subshopID' => $shopId, 'referer' => '', 'internalcomment' => '', 'failedlogins' => 0, 'firstlogin' => $firstLogin,
            'password_change_date' => '2026-01-01 00:00:00',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param list<string> $dates
     *
     * @return list<int>
     */
    private function createBlogArticles(array $dates): array
    {
        $ids = [];
        foreach ($dates as $date) {
            $this->connection->insert('s_blog', [
                'title' => self::MAIL, 'active' => 1, 'short_description' => '', 'description' => '', 'display_date' => $date, 'category_id' => 17, 'template' => '',
            ]);
            $ids[] = (int) $this->connection->lastInsertId();
        }

        return $ids;
    }
}
