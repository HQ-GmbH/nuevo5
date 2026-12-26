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

namespace Shopware\Tests\Functional\Controllers\Backend;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class AnalyticsListsTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PERIOD = ['fromDate' => '2031-05-01', 'toDate' => '2031-05-31', 'limit' => 25];

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testCustomersBySalutation(): void
    {
        foreach (['mr' => 1, 'ms' => 1, 'not_defined' => 2] as $salutation => $orders) {
            $userId = $this->createCustomer($salutation, '1980-01-01');
            for ($i = 0; $i < $orders; ++$i) {
                $this->createOrder($userId, 10, '');
            }
        }

        $result = $this->callBackend('analytics/getCustomers', self::PERIOD);

        static::assertSame(1, $result['total']);
        static::assertCount(1, $result['data']);
        $row = $result['data'][0];
        static::assertSame([4, 1, 1, 2, 3], [$row['orderCount'], $row['male'], $row['female'], $row['otherSalutation'], $row['registration']]);
    }

    public function testReferrersWithTheHighestTurnoverFirst(): void
    {
        $userId = $this->createCustomer('mr', '1980-01-01');
        $this->createOrder($userId, 10, 'https://klein.example/');
        $this->createOrder($userId, 500, 'https://gross.example/');

        $result = $this->callBackend('analytics/getReferrerRevenue', self::PERIOD);

        static::assertSame(['gross.example', 'klein.example'], array_column($result['data'], 'host'));
        static::assertSame(2, $result['total']);
    }

    public function testAgeCountsFullYears(): void
    {
        $birthday = (new DateTimeImmutable('today'))->modify('-60 years');
        $this->createCustomer('mr', $birthday->format('Y-m-d'));
        $this->createCustomer('mr', $birthday->modify('+1 day')->format('Y-m-d'));

        $result = $this->callBackend('analytics/getCustomerAge', self::PERIOD);

        static::assertSame([59 => 1, 60 => 1], array_column($result['data'], 'count', 'age'));
        static::assertSame(2, $result['total']);
    }

    private function createCustomer(string $salutation, string $birthday): int
    {
        $this->connection->insert('s_user', [
            'password' => 'x', 'encoder' => 'bcrypt', 'email' => uniqid('test', true) . '@example.com', 'firstlogin' => '2031-05-10', 'lastlogin' => '2031-05-10 10:00:00', 'subshopID' => 1, 'customergroup' => 'EK',
            'salutation' => $salutation, 'firstname' => 'Test', 'lastname' => 'Test', 'birthday' => $birthday,
        ]);
        $userId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_user_addresses', [
            'user_id' => $userId, 'salutation' => $salutation, 'firstname' => 'Test', 'lastname' => 'Test', 'street' => 'Weg 1', 'zipcode' => '1', 'city' => 'Ort', 'country_id' => 2,
        ]);
        $this->connection->update('s_user', ['default_billing_address_id' => (int) $this->connection->lastInsertId()], ['id' => $userId]);

        return $userId;
    }

    private function createOrder(int $userId, float $amount, string $referrer): void
    {
        /** @var array<string, mixed> $order */
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE status = 0 LIMIT 1');
        unset($order['id']);
        $this->connection->insert('s_order', [
            'ordernumber' => uniqid('A', false), 'userID' => $userId, 'invoice_amount' => $amount, 'invoice_amount_net' => $amount, 'ordertime' => '2031-05-10 12:00:00', 'referer' => $referrer, 'status' => 0, 'temporaryID' => '',
        ] + $order);
    }
}
