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

namespace Shopware\Tests\Functional\Components\Api;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\PrivilegeException;
use Shopware\Components\Api\Resource;
use Shopware\Models\User\Role;
use Shopware\Tests\Functional\Traits\BackendRoleTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Rights of a role in the REST API, with the roles and rights of the backend.
 */
class ResourceRightsTest extends Enlight_Components_Test_Controller_TestCase
{
    use BackendRoleTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const LOGIN_DATA = ['hashPassword', 'encoderName', 'sessionId', 'confirmationKey'];

    protected function tearDown(): void
    {
        $this->getContainer()->reset('acl');
        $this->getContainer()->get('models')->clear();
        parent::tearDown();
    }

    /**
     * @param class-string<Resource\Resource> $class
     * @param array<string, list<string>>     $rights
     */
    #[DataProvider('resources')]
    public function testNeedsTheRightOfTheModule(string $class, string $privilege, array $rights, bool $openForReading): void
    {
        static::assertSame($openForReading, $this->mayDo($class, 'read', []));
        static::assertFalse($this->mayDo($class, $privilege, []));
        static::assertTrue($this->mayDo($class, $privilege, $rights));
    }

    /**
     * @return iterable<string, array{class-string<Resource\Resource>, string, array<string, list<string>>, bool}>
     */
    public static function resources(): iterable
    {
        yield 'address' => [Resource\Address::class, 'update', ['customer' => ['update']], false];
        yield 'cache' => [Resource\Cache::class, 'delete', ['performance' => ['clear']], false];
        yield 'country' => [Resource\Country::class, 'update', ['config' => ['update']], true];
        yield 'customer group' => [Resource\CustomerGroup::class, 'create', ['config' => ['create']], true];
        yield 'manufacturer' => [Resource\Manufacturer::class, 'delete', ['supplier' => ['delete']], true];
        yield 'media' => [Resource\Media::class, 'create', ['mediamanager' => ['create']], true];
        yield 'payment' => [Resource\PaymentMethods::class, 'update', ['payment' => ['update']], true];
        yield 'property group' => [Resource\PropertyGroup::class, 'create', ['property' => ['create']], true];
        yield 'shop' => [Resource\Shop::class, 'delete', ['config' => ['delete']], true];
        yield 'variant' => [Resource\Variant::class, 'update', ['article' => ['save']], false];
        yield 'article' => [Resource\Article::class, 'update', ['article' => ['save']], false];
        yield 'customer' => [Resource\Customer::class, 'update', ['customer' => ['update']], false];
    }

    public function testCustomersAreReturnedWithoutLoginData(): void
    {
        $resource = $this->resource(Resource\Customer::class, ['customer' => ['read', 'detail']]);
        $list = $resource->getList(0, 2);
        static::assertNotEmpty($list['data']);
        foreach ([...$list['data'], $resource->getOne(1)] as $customer) {
            static::assertIsArray($customer);
            static::assertArrayHasKey('email', $customer);
            static::assertSame([], array_intersect(self::LOGIN_DATA, array_keys($customer)));
        }

        $this->expectException(CustomValidationException::class);
        $resource->getList(0, 2, [['property' => 'customer.hashPassword', 'value' => 'a']]);
    }

    public function testOrdersAreReturnedWithoutLoginDataOfTheCustomer(): void
    {
        $order = $this->resource(Resource\Order::class, ['order' => ['read']])->getOne(57);
        static::assertIsArray($order);
        static::assertArrayHasKey('customer', $order);
        static::assertSame([], array_intersect(self::LOGIN_DATA, array_keys($order['customer'])));
    }

    public function testOwnSqlOfTheShippingMethodNeedsItsRight(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->executeStatement('UPDATE s_premium_dispatch SET bind_sql = ?, calculation_sql = ? WHERE id = (SELECT dispatchID FROM s_order WHERE id = 57)', ['n5 condition', 'n5 costs']);
        foreach ([
            [['order' => ['read']], null, null],
            [['order' => ['read'], 'shipping' => ['sql_rule']], 'n5 condition', 'n5 costs'],
        ] as [$rights, $condition, $costs]) {
            $order = $this->resource(Resource\Order::class, $rights)->getOne(57);
            static::assertIsArray($order);
            static::assertSame([$condition, $costs], [$order['dispatch']['bindSql'], $order['dispatch']['calculationSql']]);
            static::assertNotEmpty($order['dispatch']['name']);
        }
    }

    public function testTranslationsNeedTheRightForTheirRecords(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        foreach (['article' => 1, 'config_mails' => 1] as $type => $key) {
            $connection->executeStatement(
                'INSERT IGNORE INTO s_core_translations (objecttype, objectdata, objectkey, objectlanguage, dirty) VALUES (?, ?, ?, 2, 0)',
                [$type, serialize(['n5' => 'x']), $key]
            );
        }
        $resource = $this->resource(Resource\Translation::class, ['article' => ['read', 'save']]);
        $types = array_unique(array_column($resource->getList(0, 100000)['data'], 'type'));
        static::assertContains('article', $types);
        static::assertNotContains('config_mails', $types);

        $this->expectException(PrivilegeException::class);
        $resource->update(1, ['type' => 'config_mails', 'shopId' => 2, 'data' => ['subject' => 'x']]);
    }

    public function testReviewsOfAnArticleNeedTheRightsOfTheReviewModule(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $articleId = (int) $connection->fetchOne('SELECT MIN(id) FROM s_articles WHERE main_detail_id IN (SELECT id FROM s_articles_details)');
        $headlines = static fn (): array => $connection->fetchFirstColumn('SELECT headline FROM s_articles_vote WHERE articleID = ?', [$articleId]);
        $before = $headlines();
        $review = ['name' => 'n5', 'headline' => 'n5 review', 'comment' => 'n5', 'points' => 5, 'datum' => '2026-01-01 10:00:00', 'active' => true, 'email' => 'test@example.com', 'answer' => ''];

        foreach ([['votes' => [$review]], ['Votes' => [$review]], ['votes' => null]] as $params) {
            try {
                $this->resource(Resource\Article::class, ['article' => ['save'], 'vote' => ['read', 'accept']])->update($articleId, $params);
                static::fail('The reviews were changed');
            } catch (PrivilegeException $e) {
                static::assertStringContainsString('vote', $e->getMessage());
            }
        }
        static::assertSame($before, $headlines());

        $this->resource(Resource\Article::class, ['article' => ['save']])->update($articleId, ['keywords' => 'n5']);
        static::assertSame($before, $headlines());

        $this->resource(Resource\Article::class, ['article' => ['save'], 'vote' => ['accept', 'comment', 'delete']])->update($articleId, ['votes' => [$review]]);
        static::assertSame(['n5 review'], $headlines());
    }

    /**
     * @template T of Resource\Resource
     *
     * @param class-string<T>             $class
     * @param array<string, list<string>> $rights
     */
    private function mayDo(string $class, string $privilege, array $rights): bool
    {
        try {
            $this->resource($class, $rights)->checkPrivilege($privilege);

            return true;
        } catch (PrivilegeException) {
            return false;
        }
    }

    /**
     * @template T of Resource\Resource
     *
     * @param class-string<T>             $class
     * @param array<string, list<string>> $rights
     *
     * @return T
     */
    private function resource(string $class, array $rights): Resource\Resource
    {
        $role = $this->getContainer()->get('models')->find(Role::class, $this->createRole($rights));
        static::assertInstanceOf(Role::class, $role);
        $this->getContainer()->reset('acl');
        $service = $this->getContainer()->get(match ($class) {
            Resource\Address::class => 'shopware.api.address',
            Resource\Article::class => 'shopware.api.article',
            Resource\Cache::class => 'shopware.api.cache',
            Resource\Country::class => 'shopware.api.country',
            Resource\CustomerGroup::class => 'shopware.api.customer_group',
            Resource\Manufacturer::class => 'shopware.api.manufacturer',
            Resource\Media::class => 'shopware.api.media',
            Resource\PaymentMethods::class => 'shopware.api.payment_methods',
            Resource\PropertyGroup::class => 'shopware.api.propertygroup',
            Resource\Shop::class => 'shopware.api.shop',
            Resource\Variant::class => 'shopware.api.variant',
            Resource\Order::class => 'shopware.api.order',
            Resource\Customer::class => 'shopware.api.customer',
            Resource\Translation::class => 'shopware.api.translation',
            default => $class,
        });
        static::assertInstanceOf($class, $service);
        $resource = clone $service;
        $resource->setAcl($this->getContainer()->get('acl'));
        $resource->setRole($role);

        return $resource;
    }
}
