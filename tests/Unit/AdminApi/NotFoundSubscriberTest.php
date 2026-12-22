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

namespace Shopware\Tests\Unit\AdminApi;

use Enlight_Controller_EventArgs;
use Enlight_Controller_Request_RequestHttp;
use Enlight_Controller_Response_ResponseHttp;
use Nuevo5\AdminApi\NotFound\NotFoundAddress;
use Nuevo5\AdminApi\NotFound\NotFoundLog;
use Nuevo5\AdminApi\NotFound\NotFoundSettings;
use Nuevo5\AdminApi\NotFound\NotFoundSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;
use Symfony\Component\DependencyInjection\Container;

/**
 * Which requests are written down, and the mark of cached pages (docs/backend/not-found-pages.md).
 */
class NotFoundSubscriberTest extends TestCase
{
    public function testMarksTheCachedPage(): void
    {
        $log = $this->createMock(NotFoundLog::class);
        $log->expects(static::once())->method('add');
        $response = $this->shutdown($log, '/alt', cacheIds: ';a1;c3;');
        static::assertSame(';a1;c3;' . NotFoundSubscriber::cacheId((string) NotFoundAddress::of('/alt')?->hash(1)) . ';', $response->headers->get('x-shopware-cache-id'));
    }

    /**
     * @param array<string, mixed> $request
     */
    #[DataProvider('ignored')]
    public function testIgnores(array $request): void
    {
        $log = $this->createMock(NotFoundLog::class);
        $log->expects(static::never())->method('add');
        $this->shutdown($log, ...$request);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function ignored(): iterable
    {
        yield 'switched off' => [['path' => '/alt', 'active' => false]];
        yield 'page found' => [['path' => '/alt', 'status' => 200]];
        yield 'form' => [['path' => '/alt', 'method' => 'POST']];
        yield 'part of a page' => [['path' => '/widgets/alt', 'module' => 'widgets']];
        yield 'picture' => [['path' => '/media/image/alt.jpg']];
    }

    public function testAFailureDoesNotReachTheVisitor(): void
    {
        $log = static::createStub(NotFoundLog::class);
        $log->method('add')->willThrowException(new RuntimeException('geheim'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('warning')->with(static::logicalNot(static::stringContains('geheim')));
        static::assertSame(404, $this->shutdown($log, '/alt', logger: $logger)->getStatusCode());
    }

    private function shutdown(NotFoundLog $log, string $path, int $status = 404, string $method = 'GET', string $module = 'frontend', bool $active = true, ?string $cacheIds = null, ?LoggerInterface $logger = null): Enlight_Controller_Response_ResponseHttp
    {
        $request = new Enlight_Controller_Request_RequestHttp();
        $request->setMethod($method);
        $request->setPathInfo($path);
        $request->setModuleName($module);
        $response = new Enlight_Controller_Response_ResponseHttp();
        $response->setStatusCode($status);
        if ($cacheIds !== null) {
            $response->headers->set('x-shopware-cache-id', $cacheIds);
        }
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturnCallback(static fn (string $name): ?bool => $name === NotFoundSettings::ACTIVE ? $active : null);
        $shop = static::createStub(Shop::class);
        $shop->method('getId')->willReturn(1);
        $container = new Container();
        $container->set('shop', $shop);
        $settings = static fn (): NotFoundSettings => throw new RuntimeException('Only needed at night.');
        (new NotFoundSubscriber($log, $settings, $config, $container, $logger ?? static::createStub(LoggerInterface::class)))
            ->onShutdown(new Enlight_Controller_EventArgs(['request' => $request, 'response' => $response]));

        return $response;
    }
}
