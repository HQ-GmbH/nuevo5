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

namespace Shopware\Tests\Unit\Bundle\PluginInstallerBundle;

use PHPUnit\Framework\TestCase;
use Shopware\Bundle\PluginInstallerBundle\Exception\StoreDisabledException;
use Shopware\Bundle\PluginInstallerBundle\StoreClient;
use Shopware\Bundle\PluginInstallerBundle\Struct\StructHydrator;
use Shopware\Components\HttpClient\HttpClientInterface;
use Shopware\Components\OpenSSLVerifier;

class StoreClientDisabledTest extends TestCase
{
    public function testDisabledClientSendsNoRequests(): void
    {
        $client = $this->createDisabledClient();

        static::assertFalse($client->doPing());
        static::assertFalse($client->doTrackEvent('Some event', ['foo' => 'bar']));
    }

    public function testDisabledClientRejectsStoreRequests(): void
    {
        $this->expectException(StoreDisabledException::class);

        $this->createDisabledClient()->doGetRequest('/pluginStore/plugins');
    }

    public function testDisabledClientRejectsLogin(): void
    {
        $this->expectException(StoreDisabledException::class);

        $this->createDisabledClient()->getAccessToken('shopware-id', 'not-a-real-password');
    }

    public function testUsageTrackingIsRemovedEvenIfStoreIsEnabled(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(static::never())->method('post');
        $httpClient->expects(static::never())->method('get');

        $client = new StoreClient(
            $httpClient,
            'https://store.example.invalid',
            static::createStub(StructHydrator::class),
            static::createStub(OpenSSLVerifier::class),
            true
        );

        static::assertFalse($client->doTrackEvent('Installer started'));
    }

    public function testStoreIsDisabledByDefault(): void
    {
        $config = (string) file_get_contents(__DIR__ . '/../../../../engine/Shopware/Configs/Default.php');

        static::assertMatchesRegularExpression("/'store' => \\[\\s*(\\/\\/[^\\n]*\\s*)*'enabled' => false,\\s*'apiEndpoint' => '',/", $config);
        static::assertStringNotContainsString('api.shopware.com', $config);
    }

    private function createDisabledClient(): StoreClient
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(static::never())->method('get');
        $httpClient->expects(static::never())->method('post');
        $httpClient->expects(static::never())->method('put');
        $httpClient->expects(static::never())->method('delete');

        return new StoreClient(
            $httpClient,
            '',
            static::createStub(StructHydrator::class),
            static::createStub(OpenSSLVerifier::class),
            false
        );
    }
}
