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

namespace Shopware\Tests\Unit\Components\Filesystem\Adapter;

use Composer\InstalledVersions;
use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Google\Auth\Credentials\ServiceAccountJwtAccessCredentials;
use PHPUnit\Framework\TestCase;

/**
 * google/auth with firebase/php-jwt 7 (Roadmap D5f; GHSA-2x45-7fc3-mxwq is fixed from php-jwt 7.0.0): the credentials
 * of the storage type "gcp" sign their token locally with php-jwt. The test signs and verifies a token with a key
 * generated for the test; it does not connect to Google.
 */
class GoogleAuthJwtTest extends TestCase
{
    private const SCOPE = 'https://www.googleapis.com/auth/devstorage.full_control';

    public function testVersions(): void
    {
        static::assertTrue(version_compare((string) InstalledVersions::getVersion('firebase/php-jwt'), '7.0.0.0', '>='));
        static::assertTrue(version_compare((string) InstalledVersions::getVersion('google/auth'), '1.50.0.0', '>='));
    }

    public function testServiceAccountTokenIsSignedWithPhpJwt7(): void
    {
        [$privateKey, $publicKey] = $this->createKeyPair(2048);
        $credentials = new ServiceAccountJwtAccessCredentials([
            'type' => 'service_account',
            'client_email' => 'speicher@n5-test.iam.example.invalid',
            'client_id' => '1',
            'private_key_id' => 'n5-test',
            'private_key' => $privateKey,
        ], self::SCOPE);

        $token = $credentials->fetchAuthToken();
        static::assertIsString($token['access_token'] ?? null);

        $payload = JWT::decode($token['access_token'], new Key($publicKey, 'RS256'));
        static::assertSame('speicher@n5-test.iam.example.invalid', $payload->iss);
        static::assertSame(self::SCOPE, $payload->scope);
    }

    public function testKeysBelowTheMinimumLengthAreRejected(): void
    {
        [$privateKey] = $this->createKeyPair(1024);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Provided key is too short');
        JWT::encode(['iss' => 'n5-test'], $privateKey, 'RS256');
    }

    /**
     * @return array{string, string} private key, public key (PEM)
     */
    private function createKeyPair(int $bits): array
    {
        $key = openssl_pkey_new(['private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        static::assertNotFalse($key);
        static::assertTrue(openssl_pkey_export($key, $privateKey));
        $details = openssl_pkey_get_details($key);
        static::assertIsArray($details);

        return [(string) $privateKey, (string) $details['key']];
    }
}
