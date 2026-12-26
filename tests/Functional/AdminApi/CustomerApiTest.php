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
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Api\Resource\Customer as CustomerResource;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Customer list and deleting (step C3a1), detail, changing and creating (step C3a2), addresses (step C3a3), orders (step C3a4),
 * unlocking and turning guests into accounts (step C3a5), payment method and bank data (step C3a7)
 * through the Admin API (docs/admin-api/customers.md).
 */
class CustomerApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->marker = 'n5c' . bin2hex(random_bytes(4));
    }

    public function testListSearchFilterAndSort(): void
    {
        $guest = $this->insertCustomer('Zeta', 'Berlin', true, '2026-01-15');
        $customer = $this->insertCustomer('Alpha', 'Hamburg', false, null);
        $this->signIn();

        $data = $this->requestJson(200, 'GET', '/v1/customers?q=' . $this->marker . '&sort=lastname');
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

        $filtered = $this->requestJson(200, 'GET', '/v1/customers?q=' . $this->marker . '&filter[guest]=true');
        static::assertSame([$guest], array_column($filtered['data'], 'id'));
        $byCity = $this->requestJson(200, 'GET', '/v1/customers?q=' . $this->marker . '&filter[city][contains]=ambur');
        static::assertSame([$customer], array_column($byCity['data'], 'id'));

        $group = (int) $this->connection->fetchOne("SELECT id FROM s_core_customergroups WHERE groupkey = 'EK'");
        foreach (['customerGroup', '-customerGroup,lastname', 'lastname'] as $sort) {
            $ofGroup = $this->requestJson(200, 'GET', '/v1/customers?q=' . $this->marker . '&filter[customerGroupId]=' . $group . '&sort=' . $sort);
            static::assertSame(2, $ofGroup['meta']['total']);
            static::assertSame([$row['customerGroup'], $row['customerGroup']], array_column($ofGroup['data'], 'customerGroup'));
        }
        static::assertSame(0, $this->requestJson(200, 'GET', '/v1/customers?q=' . $this->marker . '&filter[customerGroupId]=99999')['meta']['total']);

        $this->requestJson(400, 'GET', '/v1/customers?filter[password]=x');
        $this->requestJson(400, 'GET', '/v1/customers?sort=country,-nope');
        $this->requestJson(401, 'GET', '/v1/customers', signedIn: false);

        $schema = $this->requestJson(200, 'GET', '/v1/customers/schema');
        static::assertSame('-id', $schema['defaultSort']);
        static::assertContains('email', array_column(array_filter($schema['columns'], static fn (array $column): bool => $column['searchable']), 'name'));

        $options = $this->requestJson(200, 'GET', '/v1/customers/filter-options');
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
        $this->signIn();

        $this->requestJson(403, 'DELETE', '/v1/customers/' . $first, csrf: false);
        $this->requestJson(204, 'DELETE', '/v1/customers/' . $first);
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_user WHERE id = ?', [$first]));
        $this->requestJson(404, 'DELETE', '/v1/customers/' . $first);
        $this->requestJson(400, 'DELETE', '/v1/customers/abc');

        $many = $this->requestJson(200, 'POST', '/v1/customers/delete', ['ids' => [$second, $first]]);
        static::assertSame(['deleted' => [$second], 'notFound' => [$first]], $many);
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_user WHERE id = ?', [$second]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user_addresses WHERE user_id IN (?, ?)', [$first, $second]));

        $this->requestJson(400, 'POST', '/v1/customers/delete', ['ids' => []]);
        $this->requestJson(400, 'POST', '/v1/customers/delete', ['ids' => ['x']]);
        $this->requestJson(400, 'POST', '/v1/customers/delete', ['ids' => range(1, 101)]);
    }

    public function testDetailAndUpdateWithConflictCheck(): void
    {
        $id = $this->insertCustomer('Detail', 'Leipzig', false, '1980-02-03');
        $this->connection->executeStatement('UPDATE s_user SET changed = ? WHERE id = ?', ['2026-12-01 08:00:00', $id]);
        $this->signIn();

        $customer = $this->requestJson(200, 'GET', '/v1/customers/' . $id);
        static::assertSame($id, $customer['id']);
        static::assertSame('Detail', $customer['lastname']);
        static::assertSame('1980-02-03', $customer['birthday']);
        static::assertSame('Leipzig', $customer['defaultBillingAddress']['city']);
        static::assertSame(0, $customer['stats']['orderCount']);
        static::assertIsArray($customer['attributes']);
        static::assertSame('2026-12-01 08:00:00', $customer['changed']);
        // Static paths are not taken for ids
        $this->requestJson(200, 'GET', '/v1/customers/schema');
        $this->requestJson(200, 'GET', '/v1/customers/form-options');
        $this->requestJson(404, 'GET', '/v1/customers/999999999');

        $change = ['changed' => $customer['changed'], 'firstname' => 'Neu', 'birthday' => '1990-05-01', 'internalComment' => 'Rückruf'];
        $this->requestJson(403, 'PUT', '/v1/customers/' . $id, $change, csrf: false);
        $updated = $this->requestJson(200, 'PUT', '/v1/customers/' . $id, $change);
        static::assertSame('Neu', $updated['firstname']);
        static::assertSame('1990-05-01', $updated['birthday']);
        static::assertSame('Rückruf', $updated['internalComment']);
        static::assertSame('Detail', $updated['lastname'], 'fields not sent stay');

        // Saved by someone else in the meantime
        $this->connection->executeStatement('UPDATE s_user SET changed = ? WHERE id = ?', ['2001-01-01 10:00:00', $id]);
        $stale = ['changed' => '2000-01-01 10:00:00', 'lastname' => 'Alt'];
        $response = $this->requestJson(409, 'PUT', '/v1/customers/' . $id, $stale);
        static::assertSame('2001-01-01 10:00:00', $response['changed']);
        $response = $this->requestJson(200, 'PUT', '/v1/customers/' . $id, $stale + ['force' => true]);
        static::assertSame('Alt', $response['lastname']);

        $hash = $this->connection->fetchOne('SELECT password FROM s_user WHERE id = ?', [$id]);
        $this->requestJson(200, 'PUT', '/v1/customers/' . $id, ['changed' => null, 'force' => true, 'newPassword' => 'ein-langes-Passwort']);
        $newHash = $this->connection->fetchOne('SELECT password FROM s_user WHERE id = ?', [$id]);
        static::assertNotSame($hash, $newHash);
        static::assertNotSame('ein-langes-Passwort', $newHash);

        $invalid = ['changed' => null, 'force' => true, 'email' => 'kein-mail', 'firstname' => '  ', 'newPassword' => 'a', 'unknownField' => 1];
        $errors = $this->requestJson(422, 'PUT', '/v1/customers/' . $id, $invalid)['errors'];
        static::assertContains(['field' => 'email', 'code' => 'format'], $errors);
        static::assertContains(['field' => 'firstname', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'newPassword', 'code' => 'length'], $errors);
        static::assertContains(['field' => 'unknownField', 'code' => 'unknown'], $errors);
        static::assertSame('Neu', $this->connection->fetchOne('SELECT firstname FROM s_user WHERE id = ?', [$id]), 'nothing saved');

        $other = $this->insertCustomer('Andere', 'Kiel', false, null);
        $taken = (string) $this->connection->fetchOne('SELECT email FROM s_user WHERE id = ?', [$other]);
        $response = $this->requestJson(422, 'PUT', '/v1/customers/' . $id, ['changed' => null, 'force' => true, 'email' => $taken]);
        static::assertSame([['field' => 'email', 'code' => 'taken']], $response['errors']);

        // "changed" is required
        $this->requestJson(400, 'PUT', '/v1/customers/' . $id, ['firstname' => 'Ohne']);
    }

    /**
     * The shop context of an earlier step of the same process (here: the default shop) must not decide on the shop.
     */
    public function testCreateInAnotherShopThanTheCurrentContext(): void
    {
        $this->connection->insert('s_core_shops', ['main_id' => 1, 'name' => $this->marker, 'position' => 0, 'category_id' => 3, 'locale_id' => 2, 'currency_id' => 1, 'customer_group_id' => 1, 'customer_scope' => 0, '`default`' => 0, 'active' => 1, 'hosts' => '', 'secure' => 0]);
        $languageShop = (int) $this->connection->lastInsertId();
        $this->getContainer()->get(ContextServiceInterface::class)->initializeShopContext();
        $resource = $this->getContainer()->get(CustomerResource::class);

        foreach ([1, $languageShop, 1] as $number => $shop) {
            $customer = $resource->create([
                'shopId' => $shop,
                'email' => $this->marker . $number . '@example.org',
                'password' => 'ein-langes-Passwort',
                'firstname' => 'Neue',
                'lastname' => 'Kundin',
                'salutation' => 'ms',
                'billing' => ['salutation' => 'ms', 'firstname' => 'Neue', 'lastname' => 'Kundin', 'street' => 'Weg 1', 'zipcode' => '04109', 'city' => 'Leipzig', 'country' => 2],
                'sendOptinMail' => false,
            ]);
            static::assertSame($shop, (int) $this->connection->fetchOne('SELECT language FROM s_user WHERE id = ?', [$customer->getId()]));
        }
    }

    public function testCreate(): void
    {
        $this->signIn();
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

        $created = $this->requestJson(201, 'POST', '/v1/customers', $new);
        static::assertSame($email, $created['email']);
        static::assertFalse($created['active']);
        static::assertSame($shop, $created['languageShopId'], 'the shop, not the language of its locale');
        static::assertSame($this->connection->fetchOne('SELECT l.language FROM s_core_shops s JOIN s_core_locales l ON l.id = s.locale_id WHERE s.id = ?', [$shop]), $created['language']);
        static::assertSame('Leipzig', $created['defaultBillingAddress']['city']);
        static::assertSame($created['defaultBillingAddress']['id'], $created['defaultShippingAddress']['id']);
        $row = $this->connection->fetchAssociative('SELECT password, active, accountmode FROM s_user WHERE id = ?', [$created['id']]);
        static::assertIsArray($row);
        static::assertSame(0, (int) $row['active']);
        static::assertSame(0, (int) $row['accountmode']);
        static::assertNotSame('ein-langes-Passwort', $row['password']);
        static::assertNotSame('', (string) $row['password']);

        $response = $this->requestJson(422, 'POST', '/v1/customers', $new);
        static::assertContains(['field' => 'email', 'code' => 'taken'], $response['errors']);

        $missing = $new;
        unset($missing['billingAddress'], $missing['newPassword']);
        $missing['email'] = $this->marker . '.zwei@example.org';
        $errors = $this->requestJson(422, 'POST', '/v1/customers', $missing)['errors'];
        static::assertContains(['field' => 'billingAddress', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'newPassword', 'code' => 'required'], $errors);

        $badAddress = $new;
        $badAddress['email'] = $this->marker . '.drei@example.org';
        $badAddress['billingAddress'] = ['street' => '', 'countryId' => 999999, 'fax' => '1'];
        $errors = $this->requestJson(422, 'POST', '/v1/customers', $badAddress)['errors'];
        static::assertContains(['field' => 'billingAddress.street', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'billingAddress.countryId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'billingAddress.fax', 'code' => 'unknown'], $errors);
    }

    public function testAddresses(): void
    {
        $id = $this->insertCustomer('Adresse', 'Dresden', false, null);
        $other = $this->insertCustomer('Fremd', 'Erfurt', false, null);
        $this->signIn();
        $default = (int) $this->connection->fetchOne('SELECT default_billing_address_id FROM s_user WHERE id = ?', [$id]);
        $foreign = (int) $this->connection->fetchOne('SELECT default_billing_address_id FROM s_user WHERE id = ?', [$other]);
        $country = (int) $this->connection->fetchOne('SELECT id FROM s_core_countries WHERE force_state_in_registration = 0 AND active = 1 ORDER BY id LIMIT 1');
        $salutation = explode(',', (string) $this->getContainer()->get('config')->get('shopsalutations'))[0];

        $list = $this->requestJson(200, 'GET', '/v1/customers/' . $id . '/addresses');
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
        $this->requestJson(403, 'POST', '/v1/customers/' . $id . '/addresses', $new, csrf: false);
        $created = $this->requestJson(201, 'POST', '/v1/customers/' . $id . '/addresses', $new);
        static::assertSame('Hamburg', $created['city']);
        static::assertFalse($created['defaultBilling']);
        static::assertTrue($created['defaultShipping']);
        static::assertSame($created['id'], (int) $this->connection->fetchOne('SELECT default_shipping_address_id FROM s_user WHERE id = ?', [$id]));

        // Replacing: fields not sent are emptied
        $changed = $new;
        unset($changed['company'], $changed['defaultShipping']);
        $changed['city'] = 'Altona';
        $changed['defaultBilling'] = true;
        $updated = $this->requestJson(200, 'PUT', '/v1/customers/' . $id . '/addresses/' . $created['id'], $changed);
        static::assertSame('Altona', $updated['city']);
        static::assertSame('', $updated['company']);
        static::assertTrue($updated['defaultBilling']);
        static::assertTrue($updated['defaultShipping']);

        $invalid = $changed;
        $invalid['street'] = ' ';
        $invalid['countryId'] = 999999;
        $invalid['fax'] = '1';
        $errors = $this->requestJson(422, 'PUT', '/v1/customers/' . $id . '/addresses/' . $created['id'], $invalid)['errors'];
        static::assertContains(['field' => 'street', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'countryId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'fax', 'code' => 'unknown'], $errors);

        // Addresses of other customers are not reachable through this customer
        $this->requestJson(404, 'PUT', '/v1/customers/' . $id . '/addresses/' . $foreign, $changed);
        $this->requestJson(404, 'DELETE', '/v1/customers/' . $id . '/addresses/' . $foreign);

        // The new address is now the default of both kinds; the first one can be deleted
        $this->requestJson(409, 'DELETE', '/v1/customers/' . $id . '/addresses/' . $created['id']);
        $this->requestJson(204, 'DELETE', '/v1/customers/' . $id . '/addresses/' . $default);
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_user_addresses WHERE id = ?', [$default]));
    }

    public function testOrdersAndChart(): void
    {
        $id = $this->insertCustomer('Bestellung', 'Halle', false, null);
        $this->insertOrder($id, 'A', '2025-03-10 09:00:00', 100.5, 0, 17);
        $this->insertOrder($id, 'B', '2025-05-20 18:30:00', 20.0, 2, 12);
        $this->insertOrder($id, 'C', '2025-05-21 10:00:00', 999.0, -1, 17);
        $this->insertOrder($id, 'D', '2025-05-22 10:00:00', 999.0, 4, 17);
        $this->signIn();
        $base = '/v1/customers/' . $id . '/orders';

        // Orders with status -1 (cancelled) and 4 (cancelled/rejected) are left out, newest first
        $list = $this->requestJson(200, 'GET', $base);
        static::assertSame(2, $list['total']);
        static::assertSame([$this->marker . 'B', $this->marker . 'A'], array_column($list['items'], 'number'));
        $order = $list['items'][0];
        static::assertSame('2025-05-20 18:30:00', $order['orderTime']);
        static::assertSame(20.0, $order['invoiceAmount']);
        static::assertSame(2, $order['orderStatus']['id']);
        static::assertNotSame('', $order['orderStatus']['name']);
        static::assertSame(12, $order['paymentStatus']['id']);
        static::assertIsArray($order['payment']);

        $sorted = $this->requestJson(200, 'GET', $base . '?sort=invoiceAmount');
        static::assertSame([20.0, 100.5], array_column($sorted['items'], 'invoiceAmount'));
        $paged = $this->requestJson(200, 'GET', $base . '?limit=1&page=2');
        static::assertSame(2, $paged['total']);
        static::assertSame([$this->marker . 'A'], array_column($paged['items'], 'number'));
        $found = $this->requestJson(200, 'GET', $base . '?search=' . $this->marker . 'A');
        static::assertSame([$this->marker . 'A'], array_column($found['items'], 'number'));
        $byAmount = $this->requestJson(200, 'GET', $base . '?search=100,5');
        static::assertContains($this->marker . 'A', array_column($byAmount['items'], 'number'));

        foreach (['?sort=customer', '?limit=101', '?page=0', '?limit=abc'] as $invalid) {
            $this->requestJson(400, 'GET', $base . $invalid);
        }
        $this->requestJson(404, 'GET', '/v1/customers/999999999/orders');

        // Every month of the range, also those without orders
        $response = $this->requestJson(200, 'GET', $base . '/chart?from=2025-03-01&to=2025-06-30');
        static::assertSame([
            'from' => '2025-03-01',
            'to' => '2025-06-30',
            'months' => [
                ['month' => '2025-03', 'amount' => 100.5, 'count' => 1],
                ['month' => '2025-04', 'amount' => 0.0, 'count' => 0],
                ['month' => '2025-05', 'amount' => 20.0, 'count' => 1],
                ['month' => '2025-06', 'amount' => 0.0, 'count' => 0],
            ],
        ], $response);
        // The day "to" is included completely
        $lastDay = $this->requestJson(200, 'GET', $base . '/chart?from=2025-05-01&to=2025-05-20');
        static::assertSame(20.0, $lastDay['months'][0]['amount']);

        $default = $this->requestJson(200, 'GET', $base . '/chart');
        static::assertCount(12, $default['months']);
        static::assertSame(date('Y-m'), $default['months'][11]['month']);
        static::assertSame(date('Y-m-d'), $default['to']);

        foreach (['?from=2025-07-01&to=2025-06-30', '?from=2015-01-01&to=2025-06-30', '?from=2025-02-30', '?to=gestern'] as $invalid) {
            $this->requestJson(400, 'GET', $base . '/chart' . $invalid);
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
        $this->signIn();

        static::assertNotNull($this->requestJson(200, 'GET', '/v1/customers/' . $locked)['lockedUntil']);
        $this->requestJson(403, 'POST', '/v1/customers/' . $locked . '/unlock', csrf: false);
        $this->requestJson(204, 'POST', '/v1/customers/' . $locked . '/unlock');
        $row = $this->connection->fetchAssociative('SELECT lockeduntil, failedlogins FROM s_user WHERE id = ?', [$locked]);
        static::assertSame(['lockeduntil' => null, 'failedlogins' => 0], ['lockeduntil' => $row['lockeduntil'] ?? null, 'failedlogins' => (int) ($row['failedlogins'] ?? -1)]);
        static::assertNull($this->requestJson(200, 'GET', '/v1/customers/' . $locked)['lockedUntil']);
        $this->requestJson(404, 'POST', '/v1/customers/999999999/unlock');

        $this->requestJson(403, 'POST', '/v1/customers/' . $guest . '/convert-guest', csrf: false);
        $converted = $this->requestJson(200, 'POST', '/v1/customers/' . $guest . '/convert-guest');
        static::assertFalse($converted['guest']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT accountmode FROM s_user WHERE id = ?', [$guest]));
        if ($this->getContainer()->get('config')->get('shopwareManagedCustomerNumbers')) {
            static::assertNotSame('', $converted['number']);
        }

        $again = $this->requestJson(409, 'POST', '/v1/customers/' . $guest . '/convert-guest');
        static::assertSame('not_guest', $again['code']);
        $taken = $this->requestJson(409, 'POST', '/v1/customers/' . $twin . '/convert-guest');
        static::assertSame('email_taken', $taken['code']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT accountmode FROM s_user WHERE id = ?', [$twin]));
        $this->requestJson(404, 'POST', '/v1/customers/999999999/convert-guest');
    }

    public function testPaymentMethodAndBankData(): void
    {
        $id = $this->insertCustomer('Zahlung', 'Gotha', false, null);
        $prepayment = (int) $this->connection->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'prepayment'");
        $sepa = (int) $this->connection->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'sepa'");
        $debit = (int) $this->connection->fetchOne("SELECT id FROM s_core_paymentmeans WHERE name = 'debit'");
        static::assertGreaterThan(0, $prepayment * $sepa * $debit);
        $this->connection->executeStatement('UPDATE s_user SET paymentID = ?, paymentpreset = 0 WHERE id = ?', [$prepayment, $id]);
        $this->signIn();
        $path = '/v1/customers/' . $id;
        $put = function (int $status, array $body) use ($path): array {
            $changed = $this->requestJson(200, 'GET', $path)['changed'];

            return $this->requestJson($status, 'PUT', $path, $body + ['changed' => $changed]);
        };

        $options = $this->requestJson(200, 'GET', '/v1/customers/form-options');
        $kinds = array_column($options['payments'], 'kind', 'id');
        static::assertSame('sepa', $kinds[$sepa]);
        static::assertSame('debit', $kinds[$debit]);
        static::assertNull($kinds[$prepayment]);
        static::assertIsBool($options['paymentSettings']['bicRequired']);

        // Bank data only for SEPA and direct debit
        static::assertContains(['field' => 'paymentData', 'code' => 'unknown'], $put(422, ['paymentData' => ['iban' => 'DE89370400440532013000']])['errors']);
        static::assertContains(['field' => 'paymentId', 'code' => 'option'], $put(422, ['paymentId' => 999999])['errors']);

        $invalid = $put(422, ['paymentId' => $sepa, 'paymentData' => ['iban' => 'DE89 3704 0044 0532 0130 01', 'bic' => 'XX', 'fax' => '1']])['errors'];
        static::assertContains(['field' => 'paymentData.iban', 'code' => 'iban'], $invalid);
        static::assertContains(['field' => 'paymentData.bic', 'code' => 'bic'], $invalid);
        static::assertContains(['field' => 'paymentData.fax', 'code' => 'unknown'], $invalid);

        $customer = $put(200, ['paymentId' => $sepa, 'paymentData' => ['iban' => 'de89 3704 0044 0532 0130 00', 'bic' => 'COBADEFFXXX', 'bankName' => 'Testbank', 'useBillingData' => true]]);
        static::assertSame($sepa, $customer['paymentId']);
        static::assertSame($sepa, (int) $this->connection->fetchOne('SELECT paymentpreset FROM s_user WHERE id = ?', [$id]));
        static::assertCount(1, $customer['paymentData']);
        static::assertSame(['paymentId' => $sepa, 'kind' => 'sepa', 'iban' => 'DE89370400440532013000', 'bic' => 'COBADEFFXXX', 'bankName' => 'Testbank', 'useBillingData' => true, 'accountNumber' => '', 'bankCode' => '', 'accountHolder' => ''], $customer['paymentData'][0]);

        // Direct debit: all four fields are required; the SEPA data of the customer stay
        $required = $put(422, ['paymentId' => $debit, 'paymentData' => ['bankName' => 'Testbank']])['errors'];
        foreach (['accountNumber', 'bankCode', 'accountHolder'] as $field) {
            static::assertContains(['field' => 'paymentData.' . $field, 'code' => 'required'], $required);
        }
        $customer = $put(200, ['paymentId' => $debit, 'paymentData' => ['accountNumber' => '123456', 'bankCode' => '37040044', 'bankName' => 'Testbank', 'accountHolder' => 'Test Zahlung']]);
        static::assertSame($debit, $customer['paymentId']);
        $methods = array_column($customer['paymentData'], 'kind', 'paymentId');
        static::assertSame([$debit => 'debit', $sepa => 'sepa'], array_intersect_key($methods, [$debit => 1, $sepa => 1]));
        static::assertCount(2, $methods);
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_payment_data WHERE user_id = ?', [$id]));

        // Changing the data of the current method without sending paymentId
        $put(200, ['paymentData' => ['accountNumber' => '654321', 'bankCode' => '37040044', 'bankName' => 'Testbank', 'accountHolder' => 'Test Zahlung']]);
        static::assertSame('654321', $this->connection->fetchOne('SELECT account_number FROM s_core_payment_data WHERE user_id = ? AND payment_mean_id = ?', [$id, $debit]));
    }

    public function testPrivileges(): void
    {
        $id = $this->insertCustomer('Rechte', 'Fulda', false, null);
        $this->assertRoutesNeedPrivileges('customers');

        // The orders of a customer also need order/read, which the controller checks
        $orders = '/v1/customers/' . $id . '/orders';
        $this->signInWithPrivileges(['customer' => ['detail']]);
        $this->requestJson(200, 'GET', '/v1/customers/' . $id);
        $this->requestJson(403, 'GET', $orders);
        $this->requestJson(403, 'GET', $orders . '/chart');
        $this->requestJson(403, 'DELETE', '/v1/customers/' . $id);
        $this->signInWithPrivileges(['customer' => ['detail'], 'order' => ['read']]);
        $this->requestJson(200, 'GET', $orders);
        $this->requestJson(200, 'GET', $orders . '/chart');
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
}
