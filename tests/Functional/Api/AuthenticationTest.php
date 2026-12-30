<?php

declare(strict_types=1);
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

namespace Shopware\Tests\Functional\Api;

use Shopware_Components_Config;

/**
 * Sign-in to the REST API: Basic always, Digest only if the setting "nuevo5RestApiDigest" allows it.
 */
class AuthenticationTest extends AbstractApiTestCase
{
    private const PATH = '/api/version';

    private const BASIC = 'Basic realm="Shopware REST-API"';

    private mixed $before = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = $this->config()->get('nuevo5RestApiDigest');
    }

    protected function tearDown(): void
    {
        $this->config()->offsetSet('nuevo5RestApiDigest', $this->before);
        parent::tearDown();
    }

    public function testBasicWorksWithAndWithoutDigest(): void
    {
        foreach ([false, true] as $isDigestOn) {
            static::assertSame(200, $this->request($isDigestOn, 'Basic ' . base64_encode('demo:demo'))[0]);
            static::assertSame(401, $this->request($isDigestOn, 'Basic ' . base64_encode('demo:wrong'))[0]);
        }
    }

    public function testDigestWorksOnlyIfItIsSwitchedOn(): void
    {
        [$status, $challenge] = $this->request(true);
        static::assertSame(401, $status);
        static::assertStringStartsWith('Digest realm="Shopware REST-API"', $challenge);
        $digest = $this->digest($challenge);
        static::assertSame(200, $this->request(true, $digest)[0]);

        // A missing setting counts as off
        foreach ([false, null] as $off) {
            static::assertSame([401, self::BASIC], $this->request($off));
            static::assertSame([401, self::BASIC], $this->request($off, $digest));
        }
    }

    /**
     * @return array{0: int, 1: string} status and offered way to sign in
     */
    private function request(?bool $isDigestOn, ?string $authorization = null): array
    {
        // A request may load the settings again
        $this->config()->offsetSet('nuevo5RestApiDigest', $isDigestOn);
        $this->client->request('GET', self::PATH, [], [], $authorization === null ? [] : ['HTTP_Authorization' => $authorization]);
        $response = $this->client->getResponse();

        return [$response->getStatusCode(), implode(', ', $response->headers->all('WWW-Authenticate'))];
    }

    private function digest(string $challenge): string
    {
        static::assertSame(1, preg_match('/nonce="([^"]+)"/', $challenge, $nonce));
        static::assertSame(1, preg_match('/opaque="([^"]+)"/', $challenge, $opaque));
        $response = md5(implode(':', [md5('demo:Shopware REST-API:demo'), $nonce[1], '00000001', 'n5test', 'auth', md5('GET:' . self::PATH)]));

        return \sprintf(
            'Digest username="demo", realm="Shopware REST-API", nonce="%s", uri="%s", response="%s", opaque="%s", algorithm=MD5, qop=auth, nc=00000001, cnonce="n5test"',
            $nonce[1],
            self::PATH,
            $response,
            $opaque[1]
        );
    }

    private function config(): Shopware_Components_Config
    {
        return Shopware()->Container()->get('config');
    }
}
