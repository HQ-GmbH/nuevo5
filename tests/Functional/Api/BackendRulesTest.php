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
