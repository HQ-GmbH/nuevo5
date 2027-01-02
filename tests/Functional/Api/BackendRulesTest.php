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

namespace Shopware\Tests\Functional\Api;

use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Answers of the REST API where the rules of the backend apply.
 */
class BackendRulesTest extends AbstractApiTestCase
{
    use DatabaseTransactionBehaviour;

    public function testDefaultShopIsNotDeleted(): void
    {
        [$status, $answer] = $this->request('DELETE', '/api/shops/1');

        static::assertSame([409, false], [$status, $answer['success']]);
        static::assertStringContainsString('default shop', $answer['message']);
        static::assertSame(200, $this->request('GET', '/api/shops/1')[0]);
    }

    public function testUsersAreAnsweredWithoutSecrets(): void
    {
        [$status, $list] = $this->request('GET', '/api/users');
        static::assertSame(200, $status);
        [$status, $one] = $this->request('GET', '/api/users/' . $list['data'][0]['id']);
        static::assertSame(200, $status);
        foreach ([...$list['data'], $one['data']] as $user) {
            static::assertIsArray($user);
            static::assertArrayHasKey('username', $user);
            static::assertSame([], array_intersect(['apiKey', 'sessionId', 'password', 'encoder'], array_keys($user)));
        }

        static::assertSame(400, $this->request('GET', '/api/users?filter[apiKey]=demo')[0]);
    }

    public function testCustomersAreAnsweredWithoutSecrets(): void
    {
        [$status, $list] = $this->request('GET', '/api/customers?limit=2');
        static::assertSame(200, $status);
        [$status, $one] = $this->request('GET', '/api/customers/1');
        static::assertSame(200, $status);
        foreach ([...$list['data'], $one['data']] as $customer) {
            static::assertIsArray($customer);
            static::assertSame([], array_intersect(['hashPassword', 'encoderName', 'sessionId', 'confirmationKey'], array_keys($customer)));
        }
    }

    public function testListsNeedValidFiltersAndSortings(): void
    {
        foreach (['filter=%7B', 'sort=text', 'filter=5', 'sort[0][property][]=name', 'sort=%5B%7B%22property%22%3A%22name%22%2C%22direction%22%3A%5B%5D%7D%5D'] as $query) {
            [$status, $answer] = $this->request('GET', '/api/articles?limit=1&' . $query);
            static::assertSame([400, false], [$status, $answer['success']], $query);
        }
        foreach (['', 'filter=', 'filter[active]=1', 'filter[0][property]=active&filter[0][value]=1', 'sort=' . rawurlencode('[{"property":"name","direction":"ASC"}]'), 'sort[0][property]=name'] as $query) {
            [$status, $answer] = $this->request('GET', '/api/articles?limit=1&' . $query);
            static::assertSame([200, true, 1], [$status, $answer['success'], \count($answer['data'])], $query);
        }
        // Without a value: records in which the field is empty
        [$status, $answer] = $this->request('GET', '/api/articles?limit=1&filter[0][property]=name');
        static::assertSame([200, true, []], [$status, $answer['success'], $answer['data']]);
    }

    /**
     * Most columns cannot store an emoji, so nothing matches.
     */
    public function testFiltersFindNothingForAnEmoji(): void
    {
        $filters = [
            'addresses' => 'address.city', 'articles' => 'name', 'categories' => 'name', 'countries' => 'countries.name', 'customerGroups' => 'name',
            'customers' => 'email', 'manufacturers' => 'supplier.name', 'media' => 'media.name', 'orders' => 'number', 'paymentMethods' => 'payment.name',
            'propertyGroups' => 'groups.name', 'shops' => 'name', 'users' => 'username', 'variants' => 'number',
        ];
        foreach ($filters as $resource => $field) {
            [$status, $answer] = $this->request('GET', \sprintf('/api/%s?limit=1&filter[%s]=%s', $resource, $field, rawurlencode('😀')));
            static::assertSame([200, []], [$status, $answer['data'] ?? null], $resource);
        }
    }

    public function testFiltersNeedNoAlias(): void
    {
        $filters = [
            'addresses' => ['address.id', 1], 'countries' => ['countries.name', 'Deutschland'], 'manufacturers' => ['supplier.name', '%a%'],
            'media' => ['media.name', '%a%'], 'paymentMethods' => ['payment.name', 'invoice'], 'propertyGroups' => ['groups.name', '%e%'],
        ];
        foreach ($filters as $resource => [$field, $value]) {
            $value = rawurlencode((string) $value);
            $list = fn (string $query): array => $this->request('GET', '/api/' . $resource . '?limit=5&' . $query);
            [$status, $expected] = $list('filter[' . $field . ']=' . $value);
            static::assertSame(200, $status, $resource);
            static::assertNotSame([], $expected['data'], $resource);
            $field = explode('.', $field)[1];
            static::assertSame([200, $expected], $list('filter[' . $field . ']=' . $value), $resource);
            static::assertSame([], $list('filter[' . $field . ']=n5-none')[1]['data'], $resource);
            static::assertSame([200, $expected], $list('filter[0][property]=' . $field . '&filter[0][value]=' . $value), $resource);
        }
    }

    public function testSortingsNeedNoAlias(): void
    {
        $aliases = ['addresses' => 'address', 'countries' => 'countries', 'manufacturers' => 'supplier', 'media' => 'media', 'paymentMethods' => 'payment', 'propertyGroups' => 'groups'];
        foreach ($aliases as $resource => $alias) {
            $list = fn (string $property, string $direction): array => $this->request('GET', \sprintf('/api/%s?limit=5&sort[0][property]=%s&sort[0][direction]=%s', $resource, $property, $direction));
            [$status, $expected] = $list($alias . '.id', 'DESC');
            static::assertSame(200, $status, $resource);
            static::assertNotSame([], $expected['data'], $resource);
            static::assertSame([200, $expected], $list('id', 'DESC'), $resource);
            static::assertSame($list($alias . '.id', 'ASC'), $list('id', 'ASC'), $resource);
        }
    }

    /**
     * @return array{int, array<string, mixed>}
     */
    private function request(string $method, string $url): array
    {
        $this->authenticatedApiRequest($method, $url);
        $response = $this->client->getResponse();

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR)];
    }
}
