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

namespace Shopware\Tests\Unit\Bundle\PluginInstallerBundle\Service;

use PHPUnit\Framework\TestCase;
use Shopware\Bundle\PluginInstallerBundle\Service\AccountManagerService;
use Shopware\Bundle\PluginInstallerBundle\StoreClient;
use Shopware\Bundle\PluginInstallerBundle\Struct\StructHydrator;
use Shopware\Components\HttpClient\HttpClientInterface;
use Shopware\Components\HttpClient\RequestException;
use Shopware\Components\HttpClient\Response;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\OpenSSLVerifier;
use Shopware_Components_Snippet_Manager;

/**
 * Finding B1 of the store concept: the plugin manager treated a disabled store as available, because the result of
 * the ping was not evaluated. isStoreAvailable() is what PluginManager::checkStoreApi() now relies on.
 */
class AccountManagerServiceStoreAvailabilityTest extends TestCase
{
    public function testDisabledStoreIsNotAvailableAndNotAsked(): void
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(static::never())->method('get');
        $httpClient->expects(static::never())->method('post');

        static::assertFalse($this->createService($httpClient, false)->isStoreAvailable());
    }

    public function testEnabledStoreAnsweringThePingIsAvailable(): void
    {
        static::assertTrue($this->createService($this->createPingClient('true'), true)->isStoreAvailable());
    }

    public function testEnabledStoreWithFalsyPingIsNotAvailable(): void
    {
        static::assertFalse($this->createService($this->createPingClient('false'), true)->isStoreAvailable());
    }

    public function testFailingPingIsNotAvailableAndThrowsNothing(): void
    {
        $httpClient = static::createStub(HttpClientInterface::class);
        $httpClient->method('get')->willThrowException(new RequestException('Connection refused'));

        static::assertFalse($this->createService($httpClient, true)->isStoreAvailable());
    }

    private function createPingClient(string $body): HttpClientInterface
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(static::once())
            ->method('get')
            ->with('https://store.example.invalid/ping')
            ->willReturn(new Response('200', ['x-shopware-signature' => ['test-signature']], $body));

        return $httpClient;
    }

    private function createService(HttpClientInterface $httpClient, bool $enabled): AccountManagerService
    {
        $verifier = static::createStub(OpenSSLVerifier::class);
        $verifier->method('isSystemSupported')->willReturn(true);
        $verifier->method('isValid')->willReturn(true);

        $storeClient = new StoreClient(
            $httpClient,
            $enabled ? 'https://store.example.invalid' : '',
            static::createStub(StructHydrator::class),
            $verifier,
            $enabled
        );

        return new AccountManagerService(
            $storeClient,
            static::createStub(StructHydrator::class),
            static::createStub(Shopware_Components_Snippet_Manager::class),
            static::createStub(ModelManager::class)
        );
    }
}
