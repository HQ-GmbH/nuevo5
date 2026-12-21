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
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer list and deleting (step C3a1), detail, changing and creating (step C3a2), addresses (step C3a3), orders (step C3a4),
 * unlocking and turning guests into accounts (step C3a5), payment method and bank data (step C3a7)
 * through the Admin API (docs/admin-api/customers.md).
 */
class CustomerApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->marker = 'n5c' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testListSearchFilterAndSort(): void
    {
        $guest = $this->insertCustomer('Zeta', 'Berlin', true, '2026-01-15');
        $customer = $this->insertCustomer('Alpha', 'Hamburg', false, null);
        $this->login();
        $cookies = $this->sessionCookie();

        $response = $this->request('GET', '/v1/customers?q=' . $this->marker . '&sort=lastname', $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $data = $this->decode($response);
        static::assertSame(2, $data['meta']['total']);
        static::assertSame([$customer, $guest], array_column($data['data'], 'id'));
        $row = $data['data'][1];
        static::assertSame('Zeta', $row['lastname']);
        static::assertSame('Berlin', $row['city']);
        static::assertTrue($row['guest']);
        static::assertSame('2026-01-15', $row['birthday']);
        static::assertIsString($row['country']);
        static::assertIsString($row['customerGroup']);
        static::assertArrayNotHasKey('password', $row);
        static::assertArrayNotHasKey('hashPassword', $row);

        $filtered = $this->decode($this->request('GET', '/v1/customers?q=' . $this->marker . '&filter[guest]=true', $cookies));
        static::assertSame([$guest], array_column($filtered['data'], 'id'));
        $byCity = $this->decode($this->request('GET', '/v1/customers?q=' . $this->marker . '&filter[city][contains]=ambur', $cookies));
        static::assertSame([$customer], array_column($byCity['data'], 'id'));

        static::assertSame(400, $this->request('GET', '/v1/customers?filter[password]=x', $cookies)->getStatusCode());
        static::assertSame(400, $this->request('GET', '/v1/customers?sort=country,-nope', $cookies)->getStatusCode());
        static::assertSame(401, $this->request('GET', '/v1/customers')->getStatusCode());

        $schema = $this->decode($this->request('GET', '/v1/customers/schema', $cookies));
        static::assertSame('-id', $schema['defaultSort']);
        static::assertContains('email', array_column(array_filter($schema['columns'], static fn (array $column): bool => $column['searchable']), 'name'));

        $options = $this->decode($this->request('GET', '/v1/customers/filter-options', $cookies));
        static::assertNotEmpty($options['customerGroups']);
        static::assertNotEmpty($options['shops']);
        static::assertNotEmpty($options['countries']);
        static::assertSame(['id', 'name', 'active'], array_keys($options['countries'][0]));
        static::assertTrue($options['countries'][0]['active'], 'active countries first');
    }

    public function testDeleteRemovesStreamAssignmentsAndNeedsCsrf(): void
    {
        $first = $this->insertCustomer('Eins', 'Köln', false, null);
        $second = $this->insertCustomer('Zwei', 'Bonn', false, null);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        static::assertSame(403, $this->request('DELETE', '/v1/customers/' . $first, $cookies)->getStatusCode(), 'without CSRF token');
        static::assertSame(204, $this->request('DELETE', '/v1/customers/' . $first, $cookies, $writing)->getStatusCode());
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_user WHERE id = ?', [$first]));
        static::assertSame(404, $this->request('DELETE', '/v1/customers/' . $first, $cookies, $writing)->getStatusCode());
        static::assertSame(400, $this->request('DELETE', '/v1/customers/abc', $cookies, $writing)->getStatusCode());

        $many = $this->request('POST', '/v1/customers/delete', $cookies, $writing, ['ids' => [$second, $first]]);
        static::assertSame(200, $many->getStatusCode(), (string) $many->getContent());
        static::assertSame(['deleted' => [$second], 'notFound' => [$first]], $this->decode($many));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_user WHERE id = ?', [$second]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user_addresses WHERE user_id IN (?, ?)', [$first, $second]));

        static::assertSame(400, $this->request('POST', '/v1/customers/delete', $cookies, $writing, ['ids' => []])->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/customers/delete', $cookies, $writing, ['ids' => ['x']])->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/customers/delete', $cookies, $writing, ['ids' => range(1, 101)])->getStatusCode());
    }

    public function testDetailAndUpdateWithConflictCheck(): void
    {
        $id = $this->insertCustomer('Detail', 'Leipzig', false, '1980-02-03');
        $this->connection->executeStatement('UPDATE s_user SET changed = ? WHERE id = ?', ['2026-12-01 08:00:00', $id]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $response = $this->request('GET', '/v1/customers/' . $id, $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $customer = $this->decode($response);
        static::assertSame($id, $customer['id']);
        static::assertSame('Detail', $customer['lastname']);
        static::assertSame('1980-02-03', $customer['birthday']);
        static::assertSame('Leipzig', $customer['defaultBillingAddress']['city']);
        static::assertSame(0, $customer['stats']['orderCount']);
        static::assertIsArray($customer['attributes']);
        static::assertSame('2026-12-01 08:00:00', $customer['changed']);
        // Static paths are not taken for ids
        static::assertSame(200, $this->request('GET', '/v1/customers/schema', $cookies)->getStatusCode());
        static::assertSame(200, $this->request('GET', '/v1/customers/form-options', $cookies)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/customers/999999999', $cookies)->getStatusCode());

        $change = ['changed' => $customer['changed'], 'firstname' => 'Neu', 'birthday' => '1990-05-01', 'internalComment' => 'Rückruf'];
        static::assertSame(403, $this->request('PUT', '/v1/customers/' . $id, $cookies, [], $change)->getStatusCode(), 'without CSRF token');
        $response = $this->request('PUT', '/v1/customers/' . $id, $cookies, $writing, $change);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $updated = $this->decode($response);
        static::assertSame('Neu', $updated['firstname']);
        static::assertSame('1990-05-01', $updated['birthday']);
        static::assertSame('Rückruf', $updated['internalComment']);
        static::assertSame('Detail', $updated['lastname'], 'fields not sent stay');

        // Saved by someone else in the meantime
        $this->connection->executeStatement('UPDATE s_user SET changed = ? WHERE id = ?', ['2001-01-01 10:00:00', $id]);
        $stale = ['changed' => '2000-01-01 10:00:00', 'lastname' => 'Alt'];
        $response = $this->request('PUT', '/v1/customers/' . $id, $cookies, $writing, $stale);
        static::assertSame(409, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame('2001-01-01 10:00:00', $this->decode($response)['changed']);
        $response = $this->request('PUT', '/v1/customers/' . $id, $cookies, $writing, $stale + ['force' => true]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame('Alt', $this->decode($response)['lastname']);

        $hash = $this->connection->fetchOne('SELECT password FROM s_user WHERE id = ?', [$id]);
        $response = $this->request('PUT', '/v1/customers/' . $id, $cookies, $writing, ['changed' => null, 'force' => true, 'newPassword' => 'ein-langes-Passwort']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $newHash = $this->connection->fetchOne('SELECT password FROM s_user WHERE id = ?', [$id]);
        static::assertNotSame($hash, $newHash);
        static::assertNotSame('ein-langes-Passwort', $newHash);

        $invalid = ['changed' => null, 'force' => true, 'email' => 'kein-mail', 'firstname' => '  ', 'newPassword' => 'a', 'unknownField' => 1];
        $response = $this->request('PUT', '/v1/customers/' . $id, $cookies, $writing, $invalid);
        static::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'email', 'code' => 'format'], $errors);
        static::assertContains(['field' => 'firstname', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'newPassword', 'code' => 'length'], $errors);
        static::assertContains(['field' => 'unknownField', 'code' => 'unknown'], $errors);
        static::assertSame('Neu', $this->connection->fetchOne('SELECT firstname FROM s_user WHERE id = ?', [$id]), 'nothing saved');

        $other = $this->insertCustomer('Andere', 'Kiel', false, null);
        $taken = (string) $this->connection->fetchOne('SELECT email FROM s_user WHERE id = ?', [$other]);
        $response = $this->request('PUT', '/v1/customers/' . $id, $cookies, $writing, ['changed' => null, 'force' => true, 'email' => $taken]);
        static::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame([['field' => 'email', 'code' => 'taken']], $this->decode($response)['errors']);

        static::assertSame(400, $this->request('PUT', '/v1/customers/' . $id, $cookies, $writing, ['firstname' => 'Ohne'])->getStatusCode(), 'changed is required');
    }

    public function testCreate(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $country = (int) $this->connection->fetchOne('SELECT id FROM s_core_countries WHERE force_state_in_registration = 0 AND active = 1 ORDER BY id LIMIT 1');
        $shop = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $group = (string) $this->connection->fetchOne('SELECT groupkey FROM s_core_customergroups ORDER BY id LIMIT 1');
        $salutation = explode(',', (string) $this->getContainer()->get('config')->get('shopsalutations'))[0];
        $email = $this->marker . '.neu@example.org';
        $new = [
            'email' => $email,
            'active' => false,
            'customerGroupKey' => $group,
            'languageShopId' => $shop,
            'salutation' => $salutation,
            'firstname' => 'Neue',
            'lastname' => 'Kundin',
            'newPassword' => 'ein-langes-Passwort',
            'billingAddress' => [
                'salutation' => $salutation, 'firstname' => 'Neue', 'lastname' => 'Kundin', 'street' => 'Weg 1',
                'zipcode' => '04109', 'city' => 'Leipzig', 'countryId' => $country, 'phone' => '0341 000000',
                'additionalAddressLine1' => 'Hof', 'additionalAddressLine2' => 'Haus 2',
            ],
        ];

        $response = $this->request('POST', '/v1/customers', $cookies, $writing, $new);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $created = $this->decode($response);
        static::assertSame($email, $created['email']);
        static::assertFalse($created['active']);
        static::assertSame('Leipzig', $created['defaultBillingAddress']['city']);
        static::assertSame($created['defaultBillingAddress']['id'], $created['defaultShippingAddress']['id']);
        $row = $this->connection->fetchAssociative('SELECT password, active, accountmode FROM s_user WHERE id = ?', [$created['id']]);
        static::assertIsArray($row);
        static::assertSame(0, (int) $row['active']);
        static::assertSame(0, (int) $row['accountmode']);
        static::assertNotSame('ein-langes-Passwort', $row['password']);
        static::assertNotSame('', (string) $row['password']);

        $response = $this->request('POST', '/v1/customers', $cookies, $writing, $new);
        static::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        static::assertContains(['field' => 'email', 'code' => 'taken'], $this->decode($response)['errors']);

        $missing = $new;
        unset($missing['billingAddress'], $missing['newPassword']);
        $missing['email'] = $this->marker . '.zwei@example.org';
        $response = $this->request('POST', '/v1/customers', $cookies, $writing, $missing);
        static::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'billingAddress', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'newPassword', 'code' => 'required'], $errors);

        $badAddress = $new;
        $badAddress['email'] = $this->marker . '.drei@example.org';
        $badAddress['billingAddress'] = ['street' => '', 'countryId' => 999999, 'fax' => '1'];
        $response = $this->request('POST', '/v1/customers', $cookies, $writing, $badAddress);
        static::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'billingAddress.street', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'billingAddress.countryId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'billingAddress.fax', 'code' => 'unknown'], $errors);
    }

    public function testAddresses(): void
    {
        $id = $this->insertCustomer('Adresse', 'Dresden', false, null);
        $other = $this->insertCustomer('Fremd', 'Erfurt', false, null);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $default = (int) $this->connection->fetchOne('SELECT default_billing_address_id FROM s_user WHERE id = ?', [$id]);
        $foreign = (int) $this->connection->fetchOne('SELECT default_billing_address_id FROM s_user WHERE id = ?', [$other]);
        $country = (int) $this->connection->fetchOne('SELECT id FROM s_core_countries WHERE force_state_in_registration = 0 AND active = 1 ORDER BY id LIMIT 1');
        $salutation = explode(',', (string) $this->getContainer()->get('config')->get('shopsalutations'))[0];

        $response = $this->request('GET', '/v1/customers/' . $id . '/addresses', $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $list = $this->decode($response);
        static::assertCount(1, $list['items']);
        static::assertSame($default, $list['items'][0]['id']);
        static::assertTrue($list['items'][0]['defaultBilling']);
        static::assertTrue($list['items'][0]['defaultShipping']);
        static::assertArrayHasKey('fields', $list['attributes']);

        $new = [
            'company' => 'Lager GmbH', 'salutation' => $salutation, 'firstname' => 'Lea', 'lastname' => 'Lager',
            'street' => 'Hafen 3', 'zipcode' => '20457', 'city' => 'Hamburg', 'countryId' => $country,
            'phone' => '040 1', 'additionalAddressLine1' => 'Tor 2', 'additionalAddressLine2' => 'Rampe', 'defaultShipping' => true,
        ];
        static::assertSame(403, $this->request('POST', '/v1/customers/' . $id . '/addresses', $cookies, [], $new)->getStatusCode(), 'without CSRF token');
        $response = $this->request('POST', '/v1/customers/' . $id . '/addresses', $cookies, $writing, $new);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $created = $this->decode($response);
        static::assertSame('Hamburg', $created['city']);
        static::assertFalse($created['defaultBilling']);
        static::assertTrue($created['defaultShipping']);
        static::assertSame($created['id'], (int) $this->connection->fetchOne('SELECT default_shipping_address_id FROM s_user WHERE id = ?', [$id]));

        // Replacing: fields not sent are emptied
        $changed = $new;
        unset($changed['company'], $changed['defaultShipping']);
        $changed['city'] = 'Altona';
        $changed['defaultBilling'] = true;
        $response = $this->request('PUT', '/v1/customers/' . $id . '/addresses/' . $created['id'], $cookies, $writing, $changed);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $updated = $this->decode($response);
        static::assertSame('Altona', $updated['city']);
        static::assertSame('', $updated['company']);
        static::assertTrue($updated['defaultBilling']);
        static::assertTrue($updated['defaultShipping']);

        $invalid = $changed;
        $invalid['street'] = ' ';
        $invalid['countryId'] = 999999;
        $invalid['fax'] = '1';
        $response = $this->request('PUT', '/v1/customers/' . $id . '/addresses/' . $created['id'], $cookies, $writing, $invalid);
        static::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        $errors = $this->decode($response)['errors'];
        static::assertContains(['field' => 'street', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'countryId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'fax', 'code' => 'unknown'], $errors);

        // Addresses of other customers are not reachable through this customer
        static::assertSame(404, $this->request('PUT', '/v1/customers/' . $id . '/addresses/' . $foreign, $cookies, $writing, $changed)->getStatusCode());
        static::assertSame(404, $this->request('DELETE', '/v1/customers/' . $id . '/addresses/' . $foreign, $cookies, $writing)->getStatusCode());

        // The new address is now the default of both kinds; the first one can be deleted
        $response = $this->request('DELETE', '/v1/customers/' . $id . '/addresses/' . $created['id'], $cookies, $writing);
        static::assertSame(409, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(204, $this->request('DELETE', '/v1/customers/' . $id . '/addresses/' . $default, $cookies, $writing)->getStatusCode());
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_user_addresses WHERE id = ?', [$default]));
    }

    public function testOrdersAndChart(): void
    {
        $id = $this->insertCustomer('Bestellung', 'Halle', false, null);
        $this->insertOrder($id, 'A', '2025-03-10 09:00:00', 100.5, 0, 17);
        $this->insertOrder($id, 'B', '2025-05-20 18:30:00', 20.0, 2, 12);
        $this->insertOrder($id, 'C', '2025-05-21 10:00:00', 999.0, -1, 17);
        $this->insertOrder($id, 'D', '2025-05-22 10:00:00', 999.0, 4, 17);
        $this->login();
        $cookies = $this->sessionCookie();
        $base = '/v1/customers/' . $id . '/orders';

        // Orders with status -1 (cancelled) and 4 (cancelled/rejected) are left out, newest first
        $response = $this->request('GET', $base, $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $list = $this->decode($response);
        static::assertSame(2, $list['total']);
        static::assertSame([$this->marker . 'B', $this->marker . 'A'], array_column($list['items'], 'number'));
        $order = $list['items'][0];
        static::assertSame('2025-05-20 18:30:00', $order['orderTime']);
        static::assertSame(20.0, $order['invoiceAmount']);
        static::assertSame(2, $order['orderStatus']['id']);
        static::assertNotSame('', $order['orderStatus']['name']);
        static::assertSame(12, $order['paymentStatus']['id']);
        static::assertIsArray($order['payment']);

        $sorted = $this->decode($this->request('GET', $base . '?sort=invoiceAmount', $cookies));
        static::assertSame([20.0, 100.5], array_column($sorted['items'], 'invoiceAmount'));
        $paged = $this->decode($this->request('GET', $base . '?limit=1&page=2', $cookies));
        static::assertSame(2, $paged['total']);
        static::assertSame([$this->marker . 'A'], array_column($paged['items'], 'number'));
        $found = $this->decode($this->request('GET', $base . '?search=' . $this->marker . 'A', $cookies));
        static::assertSame([$this->marker . 'A'], array_column($found['items'], 'number'));
        $byAmount = $this->decode($this->request('GET', $base . '?search=100,5', $cookies));
        static::assertContains($this->marker . 'A', array_column($byAmount['items'], 'number'));

        foreach (['?sort=customer', '?limit=101', '?page=0', '?limit=abc'] as $invalid) {
            static::assertSame(400, $this->request('GET', $base . $invalid, $cookies)->getStatusCode(), $invalid);
        }
        static::assertSame(404, $this->request('GET', '/v1/customers/999999999/orders', $cookies)->getStatusCode());

        // Every month of the range, also those without orders
        $response = $this->request('GET', $base . '/chart?from=2025-03-01&to=2025-06-30', $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame([
            'from' => '2025-03-01',
            'to' => '2025-06-30',
            'months' => [
                ['month' => '2025-03', 'amount' => 100.5, 'count' => 1],
                ['month' => '2025-04', 'amount' => 0.0, 'count' => 0],
                ['month' => '2025-05', 'amount' => 20.0, 'count' => 1],
                ['month' => '2025-06', 'amount' => 0.0, 'count' => 0],
            ],
        ], $this->decode($response));
        // The day "to" is included completely
        $lastDay = $this->decode($this->request('GET', $base . '/chart?from=2025-05-01&to=2025-05-20', $cookies));
        static::assertSame(20.0, $lastDay['months'][0]['amount']);

        $default = $this->decode($this->request('GET', $base . '/chart', $cookies));
        static::assertCount(12, $default['months']);
        static::assertSame(date('Y-m'), $default['months'][11]['month']);
        static::assertSame(date('Y-m-d'), $default['to']);

        foreach (['?from=2025-07-01&to=2025-06-30', '?from=2015-01-01&to=2025-06-30', '?from=2025-02-30', '?to=gestern'] as $invalid) {
            static::assertSame(400, $this->request('GET', $base . '/chart' . $invalid, $cookies)->getStatusCode(), $invalid);
        }
    }

    public function testUnlockAndConvertGuest(): void
    {
        $locked = $this->insertCustomer('Gesperrt', 'Jena', false, null);
        $this->connection->executeStatement('UPDATE s_user SET lockeduntil = DATE_ADD(NOW(), INTERVAL 1 HOUR), failedlogins = 5 WHERE id = ?', [$locked]);
        $guest = $this->insertCustomer('Gast', 'Gera', true, null);
        $this->connection->executeStatement("UPDATE s_user SET customernumber = '' WHERE id = ?", [$guest]);
        $account = $this->insertCustomer('Konto', 'Suhl', false, null);
        $twin = $this->insertCustomer('Zwilling', 'Suhl', true, null);
        $this->connection->executeStatement('UPDATE s_user SET email = (SELECT email FROM (SELECT email FROM s_user WHERE id = ?) AS a) WHERE id = ?', [$account, $twin]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        static::assertNotNull($this->decode($this->request('GET', '/v1/customers/' . $locked, $cookies))['lockedUntil']);
        static::assertSame(403, $this->request('POST', '/v1/customers/' . $locked . '/unlock', $cookies)->getStatusCode(), 'without CSRF token');
        static::assertSame(204, $this->request('POST', '/v1/customers/' . $locked . '/unlock', $cookies, $writing)->getStatusCode());
        $row = $this->connection->fetchAssociative('SELECT lockeduntil, failedlogins FROM s_user WHERE id = ?', [$locked]);
        static::assertSame(['lockeduntil' => null, 'failedlogins' => 0], ['lockeduntil' => $row['lockeduntil'] ?? null, 'failedlogins' => (int) ($row['failedlogins'] ?? -1)]);
        static::assertNull($this->decode($this->request('GET', '/v1/customers/' . $locked, $cookies))['lockedUntil']);
        static::assertSame(404, $this->request('POST', '/v1/customers/999999999/unlock', $cookies, $writing)->getStatusCode());

        static::assertSame(403, $this->request('POST', '/v1/customers/' . $guest . '/convert-guest', $cookies)->getStatusCode(), 'without CSRF token');
        $response = $this->request('POST', '/v1/customers/' . $guest . '/convert-guest', $cookies, $writing);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $converted = $this->decode($response);
        static::assertFalse($converted['guest']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT accountmode FROM s_user WHERE id = ?', [$guest]));
        if ($this->getContainer()->get('config')->get('shopwareManagedCustomerNumbers')) {
            static::assertNotSame('', $converted['number']);
        }

        $again = $this->request('POST', '/v1/customers/' . $guest . '/convert-guest', $cookies, $writing);
        static::assertSame(409, $again->getStatusCode());
        static::assertSame('not_guest', $this->decode($again)['code']);
        $taken = $this->request('POST', '/v1/customers/' . $twin . '/convert-guest', $cookies, $writing);
        static::assertSame(409, $taken->getStatusCode());
        static::assertSame('email_taken', $this->decode($taken)['code']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT accountmode FROM s_user WHERE id = ?', [$twin]));
        static::assertSame(404, $this->request('POST', '/v1/customers/999999999/convert-guest', $cookies, $writing)->getStatusCode());
    }

    public function testPaymentMethodAndBankData(): void
    {
        $id = $this->insertCustomer('Zahlung', 'Gotha', false, null);
        $prepayment = (int) $this->connection->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'prepayment'");
        $sepa = (int) $this->connection->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'sepa'");
        $debit = (int) $this->connection->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'debit'");
        static::assertGreaterThan(0, $prepayment * $sepa * $debit);
        $this->connection->executeStatement('UPDATE s_user SET paymentID = ?, paymentpreset = 0 WHERE id = ?', [$prepayment, $id]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $path = '/v1/customers/' . $id;
        $put = function (array $body) use ($path, $cookies, $writing): Response {
            $changed = $this->decode($this->request('GET', $path, $cookies))['changed'];

            return $this->request('PUT', $path, $cookies, $writing, $body + ['changed' => $changed]);
        };
        $errorsOf = fn (Response $response): array => $this->decode($response)['errors'];

        $options = $this->decode($this->request('GET', '/v1/customers/form-options', $cookies));
        $kinds = array_column($options['payments'], 'kind', 'id');
        static::assertSame('sepa', $kinds[$sepa]);
        static::assertSame('debit', $kinds[$debit]);
        static::assertNull($kinds[$prepayment]);
        static::assertIsBool($options['paymentSettings']['bicRequired']);

        // Bank data only for SEPA and direct debit
        $response = $put(['paymentData' => ['iban' => 'DE89370400440532013000']]);
        static::assertSame(422, $response->getStatusCode());
        static::assertContains(['field' => 'paymentData', 'code' => 'unknown'], $errorsOf($response));
        static::assertContains(['field' => 'paymentId', 'code' => 'option'], $errorsOf($put(['paymentId' => 999999])));

        $invalid = $errorsOf($put(['paymentId' => $sepa, 'paymentData' => ['iban' => 'DE89 3704 0044 0532 0130 01', 'bic' => 'XX', 'fax' => '1']]));
        static::assertContains(['field' => 'paymentData.iban', 'code' => 'iban'], $invalid);
        static::assertContains(['field' => 'paymentData.bic', 'code' => 'bic'], $invalid);
        static::assertContains(['field' => 'paymentData.fax', 'code' => 'unknown'], $invalid);

        $response = $put(['paymentId' => $sepa, 'paymentData' => ['iban' => 'de89 3704 0044 0532 0130 00', 'bic' => 'COBADEFFXXX', 'bankName' => 'Testbank', 'useBillingData' => true]]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $customer = $this->decode($response);
        static::assertSame($sepa, $customer['paymentId']);
        static::assertSame($sepa, (int) $this->connection->fetchOne('SELECT paymentpreset FROM s_user WHERE id = ?', [$id]));
        static::assertCount(1, $customer['paymentData']);
        static::assertSame(['paymentId' => $sepa, 'kind' => 'sepa', 'iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX', 'bankName' => 'Testbank', 'useBillingData' => true, 'accountNumber' => '', 'bankCode' => '', 'accountHolder' => ''], $customer['paymentData'][0]);

        // Direct debit: all four fields are required; the SEPA data of the customer stay
        $required = $errorsOf($put(['paymentId' => $debit, 'paymentData' => ['bankName' => 'Testbank']]));
        foreach (['accountNumber', 'bankCode', 'accountHolder'] as $field) {
            static::assertContains(['field' => 'paymentData.' . $field, 'code' => 'required'], $required);
        }
        $response = $put(['paymentId' => $debit, 'paymentData' => ['accountNumber' => '123456', 'bankCode' => '37040044', 'bankName' => 'Testbank', 'accountHolder' => 'Test Zahlung']]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $customer = $this->decode($response);
        static::assertSame($debit, $customer['paymentId']);
        $methods = array_column($customer['paymentData'], 'kind', 'paymentId');
        static::assertSame([$debit => 'debit', $sepa => 'sepa'], array_intersect_key($methods, [$debit => 1, $sepa => 1]));
        static::assertCount(2, $methods);
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_payment_data WHERE user_id = ?', [$id]));

        // Changing the data of the current method without sending paymentId
        $response = $put(['paymentData' => ['accountNumber' => '654321', 'bankCode' => '37040044', 'bankName' => 'Testbank', 'accountHolder' => 'Test Zahlung']]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame('654321', $this->connection->fetchOne('SELECT account_number FROM s_core_payment_data WHERE user_id = ? AND payment_mean_id = ?', [$id, $debit]));
    }

    /**
     * A copy of the first order of the test shop for the customer, marked with the number.
     */
    private function insertOrder(int $customerId, string $suffix, string $time, float $amount, int $status, int $cleared): void
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        unset($order['id']);
        $this->insertRow('s_order', array_merge($order, [
            'ordernumber' => $this->marker . $suffix,
            'userID' => $customerId,
            'ordertime' => $time,
            'invoice_amount' => $amount,
            'status' => $status,
            'cleared' => $cleared,
        ]));
    }

    /**
     * A copy of the first customer of the test shop with its default billing address, marked for the search.
     */
    private function insertCustomer(string $lastname, string $city, bool $guest, ?string $birthday): int
    {
        $user = $this->connection->fetchAssociative('SELECT * FROM s_user ORDER BY id LIMIT 1');
        $address = $this->connection->fetchAssociative('SELECT * FROM s_user_addresses ORDER BY id LIMIT 1');
        static::assertIsArray($user);
        static::assertIsArray($address);
        unset($user['id'], $address['id']);
        $user = array_merge($user, [
            'email' => $this->marker . '.' . strtolower($lastname) . '@example.org',
            'customernumber' => $this->marker . $lastname,
            'firstname' => 'Test',
            'lastname' => $lastname,
            'accountmode' => $guest ? 1 : 0,
            'birthday' => $birthday,
            'default_billing_address_id' => null,
            'default_shipping_address_id' => null,
        ]);
        $id = $this->insertRow('s_user', $user);
        $address = array_merge($address, ['user_id' => $id, 'city' => $city, 'zipcode' => '12345', 'lastname' => $lastname]);
        $addressId = $this->insertRow('s_user_addresses', $address);
        $this->connection->update('s_user', ['default_billing_address_id' => $addressId, 'default_shipping_address_id' => $addressId], ['id' => $id]);

        return $id;
    }

    /**
     * @param array<string, mixed> $row all columns of a row read with SELECT *
     */
    private function insertRow(string $table, array $row): int
    {
        $columns = array_map(fn (string $column): string => $this->connection->quoteIdentifier($column), array_map('strval', array_keys($row)));
        $this->connection->executeStatement(
            'INSERT INTO ' . $this->connection->quoteIdentifier($table) . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')',
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }

    private function login(): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $csrf = $this->decode($response)['csrfToken'];
        static::assertIsString($csrf);

        return $csrf;
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => 'http://localhost'];
        }

        return $this->handler->handle(Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $json !== null ? (string) json_encode($json) : null));
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookie(): array
    {
        $session = $this->getContainer()->get('backendsession');

        return [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
