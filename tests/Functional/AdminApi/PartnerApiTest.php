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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Partner program in the Admin API (docs/backend/banners-partners.md).
 */
class PartnerApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const CODE = 'N5-PARTNER';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testCreatesReadsAndChangesAPartner(): void
    {
        $this->signIn();
        $customer = $this->customer();
        $created = $this->create(['percent' => 7.5, 'cookieLifeTime' => 86400, 'customerId' => $customer, 'email' => 'partner@example.com', 'zipCode' => '10115', 'country' => 'Deutschland', 'profile' => "Zeile 1\nZeile 2"]);
        $id = (int) $created['id'];

        static::assertEquals(['N5 Partner', self::CODE, true, 7.5, 86400, $customer], [$created['company'], $created['trackingCode'], $created['active'], $created['percent'], $created['cookieLifeTime'], $created['customerId']]);
        static::assertSame([(new DateTimeImmutable())->format('Y-m-d'), 0, null, "Zeile 1\nZeile 2"], [$created['date'], $created['orderCount'], $created['phone'], $created['profile']]);
        // As the shop and the Ext JS backend read them
        $row = $this->connection->fetchAssociative('SELECT * FROM s_emarketing_partner WHERE id = ?', [$id]);
        static::assertIsArray($row);
        static::assertSame([self::CODE, 1, $customer, '10115', 'Deutschland', ''], [$row['idcode'], (int) $row['active'], (int) $row['userID'], $row['zipcode'], $row['country'], $row['phone']]);

        $changed = $this->requestJson(200, 'PUT', '/v1/partners/' . $id, ['changed' => $created['changed'], 'active' => false, 'customerId' => null, 'city' => 'Berlin']);
        static::assertSame([false, null, 'Berlin', self::CODE], [$changed['active'], $changed['customerId'], $changed['city'], $changed['trackingCode']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/partners/' . $id, ['changed' => $created['changed'], 'city' => 'Bonn'])['code']);
        $this->requestJson(200, 'PUT', '/v1/partners/' . $id, ['changed' => null, 'force' => true, 'city' => 'Bonn']);
        $this->requestJson(404, 'PUT', '/v1/partners/987654321', ['changed' => null]);
        $this->requestJson(404, 'GET', '/v1/partners/987654321');
    }

    public function testLinkOfTheActiveShops(): void
    {
        $this->signIn();
        $this->connection->update('s_core_shops', ['host' => 'n5.example', 'secure' => 1, 'base_path' => '', 'base_url' => ''], ['id' => (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1')]);
        $links = $this->create(['trackingCode' => 'N5 Ä&1'])['links'];
        static::assertSame('https://n5.example/?sPartner=N5%20%C3%84%261', $links[0]['url']);
    }

    public function testInvalidFieldsAreNamed(): void
    {
        $this->signIn();
        $customer = $this->customer();
        $this->create(['customerId' => $customer]);
        $partner = $this->create(['trackingCode' => 'N5-OTHER']);
        $path = '/v1/partners/' . $partner['id'];
        $this->connection->insert('s_user', ['customernumber' => 'N5GUEST', 'email' => 'n5guest@example.com', 'password' => '', 'confirmationkey' => '', 'accountmode' => 1, 'active' => 1, 'firstname' => 'N5', 'lastname' => 'Gast', 'sessionID' => '', 'validation' => '', 'customergroup' => 'EK', 'paymentpreset' => 0, 'language' => '1', 'subshopID' => 1, 'referer' => '', 'internalcomment' => '', 'failedlogins' => 0]);
        $guest = (int) $this->connection->lastInsertId();
        foreach ([
            [['trackingCode' => 'n5-partner'], ['trackingCode' => 'taken']],
            [['trackingCode' => 'sCampaign5'], ['trackingCode' => 'newsletter_prefix']],
            [['customerId' => $customer], ['customerId' => 'taken']],
            [['customerId' => $guest], ['customerId' => 'guest']],
            [['customerId' => 987654321], ['customerId' => 'not_found']],
            [['attributes' => ['n5_unknown' => 1]], ['attributes.n5_unknown' => 'unknown']],
        ] as [$body, $errors]) {
            $problem = $this->requestJson(422, 'PUT', $path, $body + ['changed' => null, 'force' => true]);
            static::assertSame($errors, array_column($problem['errors'], 'code', 'field'));
        }

        // Old values stay valid until they are changed
        $this->connection->update('s_emarketing_partner', ['idcode' => 'sCampaignOld', 'email' => 'n5'], ['id' => (int) $partner['id']]);
        static::assertSame('sCampaignOld', $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'trackingCode' => 'sCampaignOld', 'email' => 'n5', 'city' => 'Ulm'])['trackingCode']);

        $this->signInWithPrivileges(['partner' => ['read', 'update']]);
        $problem = $this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'customerId' => $guest]);
        static::assertSame(['customerId' => 'forbidden'], array_column($problem['errors'], 'code', 'field'));
    }

    public function testTurnoverAndCommission(): void
    {
        $this->signIn();
        $partner = $this->create(['percent' => 10]);
        $id = (int) $partner['id'];
        $today = new DateTimeImmutable('today noon');
        $this->order('N5-1', $today, 0, 110, 10, 1);
        // In another currency: 200 at 2 for 1
        $this->order('N5-2', $today, 0, 210, 10, 2);
        // Without a factor the amount counts as it is
        $this->order('N5-3', $today->modify('-2 years'), 0, 50, 0, 0);
        $this->order('N5-4', $today, 4, 1000, 0, 1);
        $this->order('0', $today, -1, 1000, 0, 1);

        $statistic = $this->requestJson(200, 'GET', '/v1/partners/' . $id . '/statistic');
        static::assertEquals([2, 200, 20, 12, 'month'], [$statistic['orders'], $statistic['turnover'], $statistic['commission'], \count($statistic['steps']), $statistic['interval']]);
        static::assertEquals(['start' => $today->format('Y-m-01'), 'orders' => 2, 'turnover' => 200, 'commission' => 20], $statistic['steps'][11]);
        $weeks = $this->requestJson(200, 'GET', '/v1/partners/' . $id . '/statistic?interval=week&from=' . $today->modify('-13 days')->format('Y-m-d') . '&to=' . $today->format('Y-m-d'));
        static::assertEquals([200, 2], [$weeks['steps'][\count($weeks['steps']) - 1]['turnover'], $weeks['orders']]);
        $this->requestJson(400, 'GET', '/v1/partners/' . $id . '/statistic?interval=week&from=2015-01-01');
        $this->requestJson(400, 'GET', '/v1/partners/' . $id . '/statistic?interval=day');

        $orders = $this->requestJson(200, 'GET', '/v1/partners/' . $id . '/orders?sort=netAmount&limit=50');
        static::assertEquals(['N5-3' => 50, 'N5-1' => 100, 'N5-2' => 100], array_column($orders['data'], 'netAmount', 'number'));
        static::assertEquals([5, 10, 10], array_column($orders['data'], 'commission'));
        static::assertNotNull($orders['data'][0]['customer']);
        static::assertSame(2, $this->requestJson(200, 'GET', '/v1/partners/' . $id . '/orders?filter[orderTime][gte]=' . $today->format('Y-m-d'))['meta']['total']);

        $row = $this->requestJson(200, 'GET', '/v1/partners?q=' . self::CODE)['data'][0];
        static::assertEquals([200, 200], [$row['monthTurnover'], $row['yearTurnover']]);
        static::assertSame([$id], array_column($this->requestJson(200, 'GET', '/v1/partners?q=' . self::CODE . '&filter[active]=1&sort=-yearTurnover')['data'], 'id'));
        static::assertSame(4, $this->requestJson(200, 'GET', '/v1/partners/' . $id)['orderCount']);

        // Customers only for those who may see them
        $this->signInWithPrivileges(['partner' => ['read', 'statistic']]);
        $order = $this->requestJson(200, 'GET', '/v1/partners/' . $id . '/orders')['data'][0];
        static::assertSame([null, null, null], [$order['customer'], $order['customerNumber'], $order['customerId']]);
        static::assertSame(3, $this->requestJson(201, 'POST', '/v1/list-exports', ['list' => '/partners/' . $id . '/orders', 'format' => 'csv', 'columns' => [['name' => 'number', 'title' => 'N']], 'query' => ''])['total']);
    }

    public function testDeletingNamesTheOrders(): void
    {
        $this->signIn();
        $unused = (int) $this->create(['trackingCode' => 'N5-UNUSED'])['id'];
        $this->requestJson(204, 'DELETE', '/v1/partners/' . $unused);
        $this->requestJson(404, 'DELETE', '/v1/partners/' . $unused);

        $id = (int) $this->create()['id'];
        $this->order('N5-1', new DateTimeImmutable(), 0, 100, 0, 1);
        $this->connection->update('s_user', ['affiliate' => $id], ['id' => $this->customer()]);
        $problem = $this->requestJson(409, 'DELETE', '/v1/partners/' . $id);
        static::assertSame(['in_use', true], [$problem['code'], $problem['forceable']]);
        static::assertEquals(['order' => 1, 'customer' => 1], array_column($problem['usages'], 'count', 'type'));
        $this->requestJson(204, 'DELETE', '/v1/partners/' . $id . '?force=1');
        static::assertSame(self::CODE, $this->connection->fetchOne("SELECT partnerID FROM s_order WHERE ordernumber = 'N5-1'"));
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function create(array $fields = []): array
    {
        return $this->requestJson(201, 'POST', '/v1/partners', $fields + ['company' => 'N5 Partner', 'trackingCode' => self::CODE]);
    }

    private function customer(): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_user WHERE accountmode = 0 ORDER BY id LIMIT 1');
    }

    private function order(string $number, DateTimeImmutable $time, int $status, float $net, float $shipping, float $factor): void
    {
        $this->connection->insert('s_order', [
            'ordernumber' => $number, 'userID' => $this->customer(), 'invoice_amount' => $net, 'invoice_amount_net' => $net, 'invoice_shipping' => $shipping, 'invoice_shipping_net' => $shipping,
            'ordertime' => $time->format('Y-m-d H:i:s'), 'status' => $status, 'transactionID' => '', 'comment' => '', 'customercomment' => '', 'internalcomment' => '', 'net' => 0, 'taxfree' => 0,
            'partnerID' => self::CODE, 'temporaryID' => '', 'referer' => '', 'trackingcode' => '', 'language' => '1', 'dispatchID' => 0, 'currency' => 'EUR', 'currencyFactor' => $factor, 'subshopID' => 1,
        ]);
    }
}
