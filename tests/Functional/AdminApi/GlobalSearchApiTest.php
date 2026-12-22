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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Components\Withdrawal\WithdrawalFixtureTrait;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Global search: what is found, and that every group needs its right.
 */
class GlobalSearchApiTest extends TestCase
{
    use AdminApiBehaviour;
    use WithdrawalFixtureTrait;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testGroupsNeedTheirOwnRight(): void
    {
        $this->requestJson(401, 'GET', '/v1/search?q=test', null, false, false);
        $this->signInWithPrivileges(['order' => ['read']]);
        static::assertSame(['orders'], array_column($this->requestJson(200, 'GET', '/v1/search?q=test')['groups'], 'name'));
        $this->signInWithPrivileges(['customer' => ['read'], 'config' => ['read']]);
        static::assertSame(['customers', 'settings'], array_column($this->requestJson(200, 'GET', '/v1/search?q=test')['groups'], 'name'));
        $this->signInWithPrivileges(['widgets' => ['read']]);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/search?q=test')['groups']);
    }

    public function testShortAndLongTexts(): void
    {
        $this->signIn();
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/search')['groups']);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/search?q=a')['groups']);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/search?q=' . rawurlencode("\u{A0}\u{A0}\u{1F600}"))['groups'], 'Only spaces and emojis');
        $this->requestJson(400, 'GET', '/v1/search?q=' . str_repeat('a', 101));
        $this->requestJson(400, 'GET', '/v1/search?query=abc');
    }

    public function testOrdersByNumberAndName(): void
    {
        $marker = 'Zz' . bin2hex(random_bytes(4));
        $number = 'N5S' . bin2hex(random_bytes(4));
        $id = $this->createOrder($this->connection, $number, 1, 5);
        $aborted = $this->createOrder($this->connection, $number . 'X', 1, -1);
        foreach ([$id, $aborted] as $orderId) {
            $address = $this->connection->fetchAssociative('SELECT * FROM s_order_billingaddress ORDER BY id LIMIT 1');
            static::assertIsArray($address);
            unset($address['id']);
            $this->insertWithdrawalRow($this->connection, 's_order_billingaddress', array_merge($address, ['orderID' => $orderId, 'company' => '', 'firstname' => 'Miriam', 'lastname' => $marker]));
        }
        $this->signIn();

        foreach ([$number, substr($number, 0, 9), $marker, 'Miriam ' . $marker, $marker . ', Miriam'] as $term) {
            $hits = $this->search($term)['orders'];
            static::assertSame([$id], array_column($hits, 'id'), $term);
            static::assertSame('Miriam ' . $marker, $hits[0]['customer']);
            static::assertSame(5, $hits[0]['status']['id']);
        }
        static::assertSame([], $this->search('Peter ' . $marker)['orders']);
        static::assertSame([], $this->search('%' . substr($marker, 2))['orders'], 'Placeholders are text');
    }

    public function testCustomersByNumberMailNameAndCompany(): void
    {
        $marker = 'Zz' . bin2hex(random_bytes(4));
        $this->connection->update('s_user', ['customernumber' => 'K' . $marker, 'email' => $marker . '@example.com', 'firstname' => 'Miriam', 'lastname' => 'L' . $marker], ['id' => 1]);
        $this->connection->executeStatement('UPDATE s_user_addresses SET company = ? WHERE user_id = 1', ['F' . $marker]);
        $this->signIn();

        foreach (['K' . $marker, $marker . '@ex', 'L' . $marker, 'Miriam L' . $marker, 'F' . $marker] as $term) {
            static::assertSame([1], array_column($this->search($term)['customers'], 'id'), $term);
        }
    }

    public function testManyAddressesOfOneCustomerDoNotHideTheOthers(): void
    {
        $company = 'Zz' . bin2hex(random_bytes(4));
        $address = $this->connection->fetchAssociative('SELECT * FROM s_user_addresses WHERE user_id = 1 ORDER BY id LIMIT 1');
        static::assertIsArray($address);
        unset($address['id']);
        $other = (int) $this->connection->fetchOne('SELECT id FROM s_user WHERE id <> 1 ORDER BY id LIMIT 1');
        static::assertGreaterThan(0, $other);
        foreach ([1, 1, 1, 1, 1, 1, $other] as $userId) {
            $this->insertWithdrawalRow($this->connection, 's_user_addresses', array_merge($address, ['user_id' => $userId, 'company' => $company]));
        }
        $this->signIn();

        static::assertSame([1, $other], array_column($this->search($company)['customers'], 'id'));
    }

    public function testArticlesByNumberAndWords(): void
    {
        $marker = 'zz' . bin2hex(random_bytes(4));
        $article = $this->connection->fetchAssociative('SELECT a.id, d.ordernumber FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id ORDER BY a.id LIMIT 1');
        static::assertIsArray($article);
        $this->connection->update('s_articles', ['name' => 'Becher blau ' . $marker], ['id' => (int) $article['id']]);
        $this->signIn();

        static::assertSame([(int) $article['id']], array_column($this->search($marker . ' becher')['articles'], 'id'));
        static::assertContains((string) $article['ordernumber'], array_column($this->search((string) $article['ordernumber'])['articles'], 'number'));
        static::assertLessThanOrEqual(5, \count($this->search('SW')['articles']));
    }

    public function testSettingsAreFoundByTheirFields(): void
    {
        $this->signIn();
        $all = $this->requestJson(200, 'GET', '/v1/search?q=mail');
        $settings = array_column($all['groups'], null, 'name')['settings'];

        static::assertNotSame([], $settings['items']);
        static::assertArrayHasKey('group', $settings['items'][0]);
    }

    /**
     * @return array<string, list<array<string, mixed>>> hits by group
     */
    private function search(string $term): array
    {
        $groups = $this->requestJson(200, 'GET', '/v1/search?q=' . rawurlencode($term))['groups'];
        foreach ($groups as $group) {
            static::assertFalse($group['failed'], $group['name']);
        }

        return array_column($groups, 'items', 'name');
    }
}
